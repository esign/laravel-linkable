# Dynamically link Laravel models

[![Latest Version on Packagist](https://img.shields.io/packagist/v/esign/laravel-linkable.svg?style=flat-square)](https://packagist.org/packages/esign/laravel-linkable)
[![Total Downloads](https://img.shields.io/packagist/dt/esign/laravel-linkable.svg?style=flat-square)](https://packagist.org/packages/esign/laravel-linkable)
![GitHub Actions](https://github.com/esign/laravel-linkable/actions/workflows/main.yml/badge.svg)

This package allows you to add a dynamic link to a Laravel model. This dynamic link may be a reference to another model or could also be an external URL. In essence, this package is just a Laravel relationship with some extra utility methods.

## Installation

You can install the package via composer:

```bash
composer require esign/laravel-linkable
```

## Usage

### Preparing your model
To make a model have a dynamic link you may add the `HasDynamicLink` trait.

```php
use Esign\Linkable\Concerns\HasDynamicLink;
use Illuminate\Database\Eloquent\Model;

class MenuItem extends Model
{
    use HasDynamicLink;
}
```

Your database structure should look like the following:

```php
Schema::create('menu_items', function (Blueprint $table) {
    $table->id();
    $table->string('dynamic_link_type')->nullable();
    $table->string('dynamic_link_url')->nullable();
    $table->string('dynamic_link_linkable_model')->nullable();
});
```

#### Internal links
In case you set the `dynamic_link_type` as `internal` the `dynamic_link_linkable_model` field will be used.
In order to know where a internal dynamic link should direct to you may implement `LinkableUrlContract` on the related model:
```php
use Esign\Linkable\Contracts\LinkableUrlContract;

class Post extends Model implements LinkableUrlContract
{
    public function linkableUrl(): ?string
    {
        return "http://localhost/posts/{$this->id}";
    }
}
```

#### External links
In case you set the `dynamic_link_type` as `external` the `dynamic_link_url` field will be used.
The value of this field should be a valid URL, e.g. `https://www.example.com`.

Only links with an `http`, `https`, `mailto` or `tel` scheme, and links without a scheme such as `/contact` or `#top`, are allowed.
For any other link, e.g. `javascript:alert(1)`, `dynamicLink()` returns `null`. See [allowing other link schemes](#allowing-other-link-schemes) to change this.

### Storing linkables
Instead of using a regular `MorphTo` relation, this package ships with a `SingleColumnMorphTo` relation.
Some CMS, including our own, do not allow for morphable relations based on two columns, e.g. `dynamic_link_linkable_type` and `dynamic_link_linkable_id`.
The `SingleColumnMorphTo` combines both the type and id fields into a single column, e.g. `dynamic_link_linkable_model`.
The value for this single column is stored in the `{model}:{id}` format, e.g. `post:1`.
You're able to use both a fully qualified class name or a value from your application's [morph map](https://laravel.com/docs/9.x/eloquent-relationships#custom-polymorphic-types), just like a regular morphTo relation.

> **Note**
> This approach is not ideal and more complex queries using this relationship may not work as expected. In case you're able to you may overwrite the `dynamicLinkLinkable` relation to use Laravel's default `MorphTo` relationship.

### Linkables overview
To create an overview of all possible linkables you can create a [MySQL view](https://dev.mysql.com/doc/refman/5.7/en/create-view.html) that creates a [union](https://dev.mysql.com/doc/refman/5.7/en/union.html) of all possible models that can be linked to:

```php
DB::statement('
    CREATE OR REPLACE VIEW linkables AS
    SELECT
        CONCAT("post:", id) AS id,
        "post" AS linkable_type,
        id AS linkable_id,
        CONCAT("Post - ", title) AS label
    FROM posts
    UNION
    SELECT
        CONCAT("comment:", id) AS id,
        "comment" AS linkable_type,
        id AS linkable_id,
        CONCAT("Comment - ", title) AS label
    FROM comments
');
```
This would create the following output:
| id | linkable_type | linkable_id | label |
| --- | --- | --- | --- |
| post:1 | post | 1 | My First Post |
| comment:1 | comment | 1 | My First Comment |
### Rendering dynamic links
This package ships with a view component that will help you render both internal and external links:
```php
use App\Models\Post;
use App\Models\MenuItem;

$post = Post::create();
$menuItemInternal = MenuItem::create([
    'dynamic_link_type' => MenuItem::$linkTypeInternal,
    'dynamic_link_url' => null,
    'dynamic_link_linkable_model' => "post:{$post->id}",
]);

$menuItemExternal = MenuItem::create([
    'dynamic_link_type' => MenuItem::$linkTypeExternal,
    'dynamic_link_url' => 'https://www.esign.eu',
    'dynamic_link_linkable_model' => null,
]);
```
> [!NOTE]
> Read the link types through a model that uses the `HasDynamicLink` trait (`MenuItem::$linkTypeInternal`, or `$model::$linkTypeInternal`), not through the trait itself. Accessing a static trait property on the trait (`HasDynamicLink::$linkTypeInternal`) is deprecated since PHP 8.6.

The view component will render an `<a>` tag, when a model of the type `external` is given, the `target="_blank"` and `rel="noopener"` attributes will be applied.
```blade
<x-linkable-dynamic-link :model="$menuItemInternal">Esign</x-linkable-dynamic-link>
<a href="https://www.esign.eu/posts/1">Esign</a>
```
```blade
<x-linkable-dynamic-link :model="$menuItemExternal">Esign</x-linkable-dynamic-link>
<a href="https://www.esign.eu" target="_blank" rel="noopener">Esign</a>
```

### Extending this package
#### Allowing other link schemes
To allow other schemes for external links, overwrite the `dynamicLinkSchemes` method on your model, or in your own trait to apply it to multiple models:
```php
use Esign\Linkable\Concerns\HasDynamicLink;

class MenuItem extends Model
{
    use HasDynamicLink;

    protected function dynamicLinkSchemes(): array
    {
        return ['http', 'https', 'mailto', 'tel', 'sms', 'whatsapp'];
    }
}
```

#### Creating your own dynamic link types
This Laravel package offers built-in support for [internal](#internal-links) and [external](#external-links) links by default.
However, in certain scenarios, you might want to introduce custom link types, such as referencing an anchor tag.
To achieve this, you can extend the package's functionality.
1. Extend the `HasDynamicLink` Trait
```php
namespace App\Models\Concerns;

use Esign\Linkable\Concerns\HasDynamicLink as BaseHasDynamicLink;

trait HasDynamicLink
{
    use BaseHasDynamicLink {
        dynamicLink as baseDynamicLink;
    }

    public static string $linkTypeAnchor = 'anchor';

    public function dynamicLink(): ?string
    {
        return match ($this->dynamicLinkType()) {
            static::$linkTypeAnchor => $this->safeUrl($this->dynamicLinkUrl()),
            default => $this->baseDynamicLink(),
        };
    }
}
```

2. Create Your Own View Component

Next, you need to create your own view component that extends the `DynamicLink` component provided by the package.
Here's how you can do that:
```php
namespace App\View\Components;

use Esign\Linkable\View\Components\DynamicLink as BaseDynamicLink;
use Illuminate\Contracts\View\View;

class DynamicLink extends BaseDynamicLink
{
    public function render(): ?View
    {
        return match ($this->model->dynamicLinkType()) {
            $this->model::$linkTypeAnchor => view('linkable.dynamic-link-anchor'),
            default => parent::render(),
        };
    }
}
```

```blade
<a {{ $attributes->merge(['href' => $model->dynamicLink()]) }}>{{ $slot }}</a>
```

3. Use Your Custom View Component

With your custom view component in place, you can now use it in your Blade templates instead of the one provided by the package:
```blade
<x-dynamic-link :model="$modelReferencingAnchorTag">
    My anchor tag
</x-dynamic-link>
```


### Testing

```bash
composer test
```

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
