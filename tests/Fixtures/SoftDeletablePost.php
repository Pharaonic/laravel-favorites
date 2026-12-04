<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Favorites\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Pharaonic\Laravel\Favorites\Concerns\HasFavorites;

class SoftDeletablePost extends Model
{
    use HasFavorites;
    use SoftDeletes;

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
