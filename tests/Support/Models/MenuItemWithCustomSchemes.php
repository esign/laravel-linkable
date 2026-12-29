<?php

namespace Esign\Linkable\Tests\Support\Models;

use Esign\Linkable\Concerns\HasDynamicLink;
use Illuminate\Database\Eloquent\Model;

class MenuItemWithCustomSchemes extends Model
{
    use HasDynamicLink;

    public $timestamps = false;
    protected $guarded = [];

    protected function dynamicLinkSchemes(): array
    {
        return ['http', 'https', 'mailto', 'tel', 'sms'];
    }
}
