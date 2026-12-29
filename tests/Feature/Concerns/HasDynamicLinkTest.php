<?php

namespace Esign\Linkable\Tests\Feature\Concerns;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Esign\Linkable\Tests\Support\Models\MenuItem;
use Esign\Linkable\Tests\Support\Models\MenuItemWithCustomSchemes;
use Esign\Linkable\Tests\Support\Models\ModelWithRegularMorphToRelation;
use Esign\Linkable\Tests\Support\Models\Post;
use Esign\Linkable\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;

final class HasDynamicLinkTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('model_with_regular_morph_to_relations', function (Blueprint $table) {
            $table->id();
            $table->string('dynamic_link_type')->nullable();
            $table->nullableMorphs('dynamic_link_linkable', 'linkable_index');
            $table->string('dynamic_link_url')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('model_with_regular_morph_to_relations');

        parent::tearDown();
    }

    #[Test]
    public function it_can_check_if_it_has_an_internal_link(): void
    {
        $post = Post::create(['title' => 'Hello World']);
        $menuItemA = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeInternal,
            'dynamic_link_linkable_model' => "post:{$post->id}",
            'dynamic_link_url' => null,
        ]);
        $menuItemB = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeInternal,
            'dynamic_link_linkable_model' => "post:non-existing-id",
            'dynamic_link_url' => null,
        ]);

        $this->assertTrue($menuItemA->hasDynamicLink());
        $this->assertFalse($menuItemB->hasDynamicLink());
    }

    #[Test]
    public function it_can_check_if_it_has_an_external_link(): void
    {
        $menuItemA = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => 'http://localhost',
        ]);
        $menuItemB = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => null,
        ]);

        $this->assertTrue($menuItemA->hasDynamicLink());
        $this->assertFalse($menuItemB->hasDynamicLink());
    }

    #[Test]
    public function it_can_get_an_internal_link(): void
    {
        $post = Post::create(['title' => 'Hello World']);
        $menuItemA = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeInternal,
            'dynamic_link_linkable_model' => "post:{$post->id}",
            'dynamic_link_url' => null,
        ]);
        $menuItemB = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeInternal,
            'dynamic_link_linkable_model' => "post:non-existing-id",
            'dynamic_link_url' => null,
        ]);

        $this->assertEquals("http://localhost/posts/{$post->id}", $menuItemA->dynamicLink());
        $this->assertNull($menuItemB->dynamicLink());
    }

    #[Test]
    public function it_can_get_null_as_a_link_when_the_link_type_isnt_internal_or_external(): void
    {
        $menuItem = MenuItem::create([
            'dynamic_link_type' => null,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => null,
        ]);

        $this->assertNull($menuItem->dynamicLink());
    }

    #[Test]
    public function it_can_get_an_external_url(): void
    {
        $post = Post::create(['title' => 'Hello World']);
        $menuItemA = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => 'http://localhost',
        ]);
        $menuItemB = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => null,
        ]);

        $this->assertEquals("http://localhost", $menuItemA->dynamicLink());
        $this->assertNull($menuItemB->dynamicLink());
    }

    #[Test]
    #[DataProvider('allowedUrls')]
    public function it_can_get_an_external_url_with_an_allowed_scheme(string $url): void
    {
        $menuItem = new MenuItem([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_url' => $url,
        ]);

        $this->assertSame($url, $menuItem->dynamicLink());
        $this->assertTrue($menuItem->hasDynamicLink());
    }

    public static function allowedUrls(): array
    {
        return [
            'https' => ['https://www.esign.eu'],
            'uppercase scheme' => ['HTTPS://www.esign.eu'],
            'surrounding whitespace' => [' https://www.esign.eu '],
            'spaces and accents in the path' => ['https://www.esign.eu/één pagina?a[]=1'],
            'mailto' => ['mailto:info@esign.eu'],
            'tel with spaces' => ['tel:+32 9 123 45 67'],
            'relative path' => ['/contact'],
            'anchor' => ['#top'],
            'query string with a colon' => ['?time=10:00'],
            'domain without a scheme' => ['www.esign.eu'],
        ];
    }

    #[Test]
    #[DataProvider('disallowedUrls')]
    public function it_can_get_null_for_an_external_url_with_a_disallowed_scheme(string $url): void
    {
        $menuItem = new MenuItem([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_url' => $url,
        ]);

        $this->assertNull($menuItem->dynamicLink());
        $this->assertFalse($menuItem->hasDynamicLink());
    }

    public static function disallowedUrls(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'mixed case' => ['JaVaScRiPt:alert(1)'],
            'leading whitespace' => [' javascript:alert(1)'],
            'leading control character' => ["\x01javascript:alert(1)"],
            'line break in the scheme' => ["java\nscript:alert(1)"],
            'tab in the scheme' => ["java\tscript:alert(1)"],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'vbscript' => ['vbscript:msgbox(1)'],
            'scheme that is not allowed by default' => ['sms:+3291234567'],
            'url without a host' => ['https://'],
        ];
    }

    #[Test]
    public function it_can_extend_the_allowed_schemes(): void
    {
        $sms = new MenuItemWithCustomSchemes([
            'dynamic_link_type' => MenuItemWithCustomSchemes::$linkTypeExternal,
            'dynamic_link_url' => 'sms:+3291234567',
        ]);
        $javascript = new MenuItemWithCustomSchemes([
            'dynamic_link_type' => MenuItemWithCustomSchemes::$linkTypeExternal,
            'dynamic_link_url' => 'javascript:alert(1)',
        ]);

        $this->assertSame('sms:+3291234567', $sms->dynamicLink());
        $this->assertNull($javascript->dynamicLink());
    }

    #[Test]
    public function it_can_check_if_a_link_is_of_type(): void
    {
        $menuItem = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => 'http://localhost',
        ]);

        $this->assertTrue($menuItem->dynamicLinkIsOfType(MenuItem::$linkTypeExternal));
        $this->assertTrue($menuItem->dynamicLinkIsOfType([MenuItem::$linkTypeExternal, MenuItem::$linkTypeInternal]));
        $this->assertFalse($menuItem->dynamicLinkIsOfType(MenuItem::$linkTypeInternal));
        $this->assertFalse($menuItem->dynamicLinkIsOfType([MenuItem::$linkTypeInternal]));
    }

    #[Test]
    public function it_can_get_the_dynamic_link_type(): void
    {
        $menuItem = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => 'http://localhost',
        ]);

        $this->assertEquals(MenuItem::$linkTypeExternal, $menuItem->dynamicLinkType());
    }

    #[Test]
    public function it_can_get_the_dynamic_link_url(): void
    {
        $menuItem = MenuItem::create([
            'dynamic_link_type' => MenuItem::$linkTypeExternal,
            'dynamic_link_linkable_model' => null,
            'dynamic_link_url' => 'http://localhost',
        ]);

        $this->assertEquals('http://localhost', $menuItem->dynamicLinkUrl());
    }

    #[Test]
    public function it_can_use_a_regular_morph_to_relation(): void
    {
        $post = Post::create(['title' => 'Hello World']);
        $menuItem = ModelWithRegularMorphToRelation::create([
            'dynamic_link_type' => MenuItem::$linkTypeInternal,
            'dynamic_link_linkable_type' => 'post',
            'dynamic_link_linkable_id' => $post->id,
            'dynamic_link_url' => null,
        ]);

        $this->assertTrue($menuItem->dynamicLinkLinkable->is($post));
    }
}
