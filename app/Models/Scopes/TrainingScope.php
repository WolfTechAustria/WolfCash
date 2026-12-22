<?php

namespace App\Models\Scopes;

use App\Support\Training;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Kassenoberflächen sehen nur Bestellungen ihres Modus: ein Gerät im
 * Training nur Trainingsbestellungen, alle anderen nur echte.
 */
class TrainingScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $mode = Training::mode();

        if ($mode !== null) {
            $builder->where($model->qualifyColumn('is_training'), $mode);
        }
    }
}
