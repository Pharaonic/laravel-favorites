<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Favorites\Models\Favorite;
use Pharaonic\Laravel\Favorites\Support\FavoriteManager;

/**
 * One row per favoriter and favoritable pair. The ids are strings, so integer,
 * UUID and ULID keys can share the table, and the unique index is what
 * keeps a pair from being favorited twice, even under concurrent requests.
 */
class CreatePharaonicFavoritesTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $name = (new Favorite)->getTable();

        if (Schema::hasTable($name)) {
            throw new RuntimeException(FavoriteManager::message('table_exists', ['table' => $name]));
        }

        Schema::create($name, function (Blueprint $table) use ($name): void {
            $table->bigIncrements('id');
            $table->string('favoriter_type', 191);
            $table->string('favoriter_id', 64);
            $table->string('favoritable_type', 191);
            $table->string('favoritable_id', 64);
            $table->timestamps();

            // Its first two columns also serve "the favorites this model gave".
            $table->unique(['favoriter_type', 'favoriter_id', 'favoritable_type', 'favoritable_id'], $name.'_unique_pair');
            $table->index(['favoritable_type', 'favoritable_id'], $name.'_favoritable_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists((new Favorite)->getTable());
    }
}
