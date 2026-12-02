<?php

namespace Esign\Linkable\View\Components;

use Esign\Linkable\Concerns\HasDynamicLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;
use InvalidArgumentException;

class DynamicLink extends Component
{
    public function __construct(public Model $model)
    {
        if (! in_array(HasDynamicLink::class, class_uses_recursive($model))) {
            throw new InvalidArgumentException(sprintf(
                'The model `%s` does not use the `%s` trait',
                get_class($model),
                HasDynamicLink::class,
            ));
        }
    }

    public function render()
    {
        // Static trait properties may only be accessed on a class using the trait (deprecated since PHP 8.6)
        return match ($this->model->dynamicLinkType()) {
            $this->model::$linkTypeInternal => view('linkable::components.dynamic-link-internal'),
            $this->model::$linkTypeExternal => view('linkable::components.dynamic-link-external'),
            // An empty string renders nothing; returning null makes Laravel look up a view named null
            default => '',
        };
    }
}
