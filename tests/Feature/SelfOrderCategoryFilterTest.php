<?php

namespace Tests\Feature;

use App\Livewire\SelfOrder\Index as SelfOrderIndex;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Setting;
use App\Models\Table;
use App\Models\TableOrderSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SelfOrderCategoryFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_categories_are_shown_by_default_and_can_be_filtered(): void
    {
        Setting::putValue(Setting::SELF_ORDERING_ENABLED, true);

        $group = ProductGroup::create(['name' => 'Getränke']);
        $beerCategory = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Bier']);
        $wineCategory = ProductCategory::create(['product_group_id' => $group->id, 'name' => 'Wein']);

        $beer = Product::create([
            'name' => 'Zwickl', 'price' => 4.5, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $beerCategory->id,
        ]);
        $wine = Product::create([
            'name' => 'Veltliner', 'price' => 5, 'available_quantity' => -1,
            'is_active' => true, 'product_category_id' => $wineCategory->id,
        ]);

        $table = Table::create(['number' => '3', 'self_order_enabled' => true]);
        $session = TableOrderSession::create([
            'table_id' => $table->id,
            'token_hash' => hash('sha256', 'tok'),
            'token' => 'tok',
            'active' => true,
        ]);

        Livewire::test(SelfOrderIndex::class, ['tableSession' => $session])
            ->assertSet('activeCategory', null)
            ->assertSee('Alle')
            ->assertSee('Zwickl')
            ->assertSee('Veltliner')
            ->call('addProduct', $wine->id)
            ->assertSet("cart.{$wine->id}.quantity", 1)
            ->call('setCategory', $beerCategory->id)
            ->assertSee('Zwickl')
            ->assertDontSee('Veltliner')
            ->call('setCategory', null)
            ->assertSee('Veltliner')
            ->call('setGroup', $group->id)
            ->assertSet('activeCategory', null);

        $this->assertNotNull($beer->id);
    }
}
