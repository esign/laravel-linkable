<?php

namespace Esign\Linkable\Tests;

use ErrorException;
use Esign\Linkable\LinkableServiceProvider;
use Esign\Linkable\Tests\Support\Models\Post;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->failOnDeprecationsInPackageCode();

        Relation::morphMap([
            'post' => Post::class,
        ]);

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('dynamic_link_type')->nullable();
            $table->string('dynamic_link_url')->nullable();
            $table->string('dynamic_link_linkable_model')->nullable();
        });

        DB::statement('
            CREATE OR REPLACE VIEW linkables AS
            SELECT
                CONCAT("post:", id) AS id,
                "post" AS linkable_type,
                id AS linkable_id,
                CONCAT("Post - ", title) AS label
            FROM posts
        ');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('posts');
        Schema::dropIfExists('menu_items');
        DB::statement("DROP VIEW IF EXISTS linkables");

        parent::tearDown();
    }

    /**
     * Turn deprecations triggered by this package's own code (src/ and tests/) into exceptions.
     * Deprecations from vendor code, e.g. Laravel 12 on PHP 8.6, are not ours to fix and are ignored.
     */
    protected function failOnDeprecationsInPackageCode(): void
    {
        $root = dirname(__DIR__);
        $previousHandler = null;

        $previousHandler = set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use ($root, &$previousHandler) {
            $isDeprecation = in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true);
            $isPackageCode = str_starts_with($file, $root . '/src/') || str_starts_with($file, $root . '/tests/');

            if ($isDeprecation) {
                if ($isPackageCode) {
                    throw new ErrorException($message, 0, $level, $file, $line);
                }

                return true;
            }

            return $previousHandler ? $previousHandler($level, $message, $file, $line) : false;
        });

        $this->beforeApplicationDestroyed(fn () => restore_error_handler());
    }

    protected function getPackageProviders($app): array
    {
        return [LinkableServiceProvider::class];
    }
}
