<?php

namespace Tests\Feature;

use App\Livewire\Admin\PricePromotions\Index as Promotions;
use App\Livewire\Admin\ProductCategories\Index as Categories;
use App\Livewire\Admin\ProductGroups\Index as Groups;
use App\Livewire\Admin\Products\Index as Products;
use App\Models\Club;
use App\Models\PricePromotion;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Umschalter „Speisekarte von“: Gesamt-Admins bearbeiten die Karte
 * eines Vereins, ohne die Kasse umzuschalten.
 */
class MenuClubSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Club $ff;

    private Club $mv;

    private ProductGroup $group;

    private ProductCategory $ffBar;

    private ProductCategory $mvBar;

    private Product $ffBier;

    private Product $mvBier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ff = Club::default();
        $this->ff->update(['name' => 'Feuerwehr', 'short_name' => 'FF']);
        $this->mv = Club::create(['name' => 'Musikverein', 'short_name' => 'MV', 'is_active' => false]);

        $this->group = ProductGroup::create(['name' => 'Getränke']);
        $this->ffBar = ProductCategory::create(['product_group_id' => $this->group->id, 'name' => 'Bier', 'tax_rate' => 20]);
        $this->mvBar = ProductCategory::create(['product_group_id' => $this->group->id, 'name' => 'Bier', 'tax_rate' => 20, 'club_id' => $this->mv->id]);
        $this->ffBier = $this->product('Zwickl', $this->ffBar);
        $this->mvBier = $this->product('Pils', $this->mvBar);
    }

    private function product(string $name, ProductCategory $category): Product
    {
        return Product::create([
            'name' => $name, 'price' => 5, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $category->id,
        ]);
    }

    private function admin(?Club $club = null): User
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'club_id' => $club?->id]);
        $this->actingAs($user);

        return $user;
    }

    private function promotion(array $products): PricePromotion
    {
        $promotion = PricePromotion::create([
            'name' => 'Happy Hour', 'is_active' => true, 'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'starts_time' => '17:00', 'ends_time' => '19:00', 'type' => PricePromotion::TYPE_PRICE, 'value' => 3,
        ]);
        $promotion->products()->sync(collect($products)->pluck('id')->all());

        return $promotion;
    }

    public function test_switch_filters_products_and_is_remembered_without_switching_the_register(): void
    {
        $this->admin();

        Livewire::test(Products::class)
            ->assertSee('Speisekarte von')
            ->assertSee('Zwickl')->assertSee('Pils')
            ->assertSeeInOrder(['Bier', '(FF)'])->assertSee('(MV)')
            ->call('pickMenuClub', $this->mv->id)
            ->assertSee('Pils')->assertDontSee('Zwickl')->assertDontSee('(MV)')
            ->assertSee('gerade pausiert');

        // Gilt auch auf den anderen Seiten
        Livewire::test(Products::class)->assertSee('Pils')->assertDontSee('Zwickl');
        Livewire::test(Categories::class)->assertViewHas('categories', fn ($rows) => $rows->modelKeys() === [$this->mvBar->id]);

        $this->assertFalse($this->mv->fresh()->is_active);
        $this->assertTrue($this->ff->fresh()->is_active);

        Livewire::test(Products::class)->call('pickMenuClub', null)->assertSee('Pils')->assertSee('Zwickl');
    }

    public function test_default_club_menu_contains_entries_without_club(): void
    {
        $this->admin();

        Livewire::test(Products::class)->call('pickMenuClub', $this->ff->id)
            ->assertSee('Zwickl')->assertDontSee('Pils');
    }

    public function test_product_can_only_be_saved_into_the_chosen_menu(): void
    {
        $this->admin();

        Livewire::test(Products::class)
            ->call('pickMenuClub', $this->mv->id)
            ->set('name', 'Radler')->set('price', '4')
            ->set('product_category_id', $this->ffBar->id)
            ->call('save')->assertHasErrors('product_category_id')
            ->set('product_category_id', $this->mvBar->id)
            ->call('save')->assertHasNoErrors();

        $this->assertSame($this->mvBar->id, Product::firstWhere('name', 'Radler')->product_category_id);
    }

    public function test_new_categories_and_groups_belong_to_the_chosen_club(): void
    {
        $this->admin();

        Livewire::test(Groups::class)
            ->call('pickMenuClub', $this->mv->id)
            ->set('name', 'Mehlspeisen')->call('save')->assertHasNoErrors();

        $group = ProductGroup::firstWhere('name', 'Mehlspeisen');
        $this->assertSame($this->mv->id, $group->club_id);

        Livewire::test(Categories::class)
            ->set('product_group_id', $group->id)->set('tax_rate', '10')->set('name', 'Kuchen')
            ->call('save')->assertHasNoErrors();
        $this->assertSame($this->mv->id, ProductCategory::firstWhere('name', 'Kuchen')->club_id);

        // Gruppen anderer Vereine stehen nicht zur Auswahl
        Livewire::test(Categories::class)
            ->call('pickMenuClub', $this->ff->id)
            ->assertViewHas('groups', fn ($rows) => $rows->modelKeys() === [$this->group->id]);
    }

    public function test_shared_group_stays_shared_when_edited_in_a_club_menu(): void
    {
        $this->admin();

        Livewire::test(Groups::class)
            ->call('pickMenuClub', $this->mv->id)
            ->call('edit', $this->group->id)
            ->set('name', 'Trinken')->call('save')->assertHasNoErrors();

        $this->assertSame('Trinken', $this->group->fresh()->name);
        $this->assertNull($this->group->fresh()->club_id);
    }

    public function test_second_tab_does_not_change_where_an_open_form_saves(): void
    {
        $this->admin();

        $first = Livewire::test(Categories::class)->call('pickMenuClub', $this->mv->id);
        Livewire::test(Categories::class)->call('pickMenuClub', $this->ff->id);

        $first->set('product_group_id', $this->group->id)->set('tax_rate', '20')->set('name', 'Wein')
            ->call('save')->assertHasNoErrors();

        $this->assertSame($this->mv->id, ProductCategory::firstWhere('name', 'Wein')->club_id);
    }

    public function test_switching_discards_a_half_edited_product(): void
    {
        $this->admin();

        Livewire::test(Products::class)
            ->call('edit', $this->ffBier->id)
            ->set('filterCategoryId', $this->ffBar->id)
            ->call('pickMenuClub', $this->mv->id)
            ->assertSet('editingId', null)->assertSet('name', '')->assertSet('filterCategoryId', null);
    }

    public function test_promotions_follow_the_chosen_menu_and_keep_foreign_products(): void
    {
        $this->admin();
        $mixed = $this->promotion([$this->ffBier, $this->mvBier]);
        $ffOnly = $this->promotion([$this->ffBier]);

        Livewire::test(Promotions::class)
            ->call('pickMenuClub', $this->mv->id)
            ->assertViewHas('promotions', fn ($rows) => $rows->modelKeys() === [$mixed->id])
            ->assertViewHas('productOptions', fn ($rows) => $rows->modelKeys() === [$this->mvBier->id])
            ->call('edit', $mixed->id)->set('name', 'Abendaktion')->call('save')->assertHasNoErrors()
            ->set('name', 'Neu')->set('value', '2')->set('productIds', [(string) $this->mvBier->id])
            ->call('save')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$this->ffBier->id, $this->mvBier->id],
            $mixed->fresh()->products->modelKeys(),
        );
        $this->assertSame($this->mv->id, PricePromotion::firstWhere('name', 'Neu')->club_id);
        $this->assertNotNull($ffOnly->fresh());
    }

    public function test_club_admins_cannot_switch_and_stay_in_their_menu(): void
    {
        session(['menu_club_id' => $this->ff->id]);
        $this->admin($this->mv);

        foreach ([Groups::class, Categories::class, Products::class, Promotions::class] as $page) {
            Livewire::test($page)->assertDontSee('Speisekarte von')
                ->call('pickMenuClub', $this->ff->id)->assertForbidden();
        }

        Livewire::test(Products::class)->assertSee('Pils')->assertDontSee('Zwickl');
    }

    public function test_no_switch_with_a_single_club(): void
    {
        $this->admin();
        session(['menu_club_id' => $this->mv->id]);
        Product::query()->whereKey($this->mvBier->id)->delete();
        $this->mvBar->delete();
        $this->mv->delete();

        foreach ([Groups::class, Categories::class, Products::class, Promotions::class] as $page) {
            Livewire::test($page)->assertOk()->assertDontSee('Speisekarte von');
        }
    }
}
