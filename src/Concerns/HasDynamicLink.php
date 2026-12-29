<?php

namespace Esign\Linkable\Concerns;

use Esign\Linkable\Contracts\LinkableUrlContract;
use Esign\Linkable\Relations\SingleColumnMorphTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Uri;

trait HasDynamicLink
{
    use HasSingleMorphToRelation;

    public static string $linkTypeInternal = 'internal';
    public static string $linkTypeExternal = 'external';

    public function dynamicLinkLinkable(): SingleColumnMorphTo
    {
        return $this->singleColumnMorphTo();
    }

    public function dynamicLink(): ?string
    {
        return match ($this->dynamicLinkType()) {
            static::$linkTypeInternal => $this->dynamicLinkLinkable instanceof LinkableUrlContract ? $this->dynamicLinkLinkable->linkableUrl() : null,
            static::$linkTypeExternal => $this->safeUrl($this->dynamicLinkUrl()),
            default => null,
        };
    }

    public function hasDynamicLink(): bool
    {
        return ! empty($this->dynamicLink());
    }

    public function dynamicLinkIsOfType(string | array $type): bool
    {
        return in_array($this->dynamicLinkType(), Arr::wrap($type));
    }

    public function dynamicLinkType(): ?string
    {
        return $this->dynamic_link_type;
    }

    public function dynamicLinkUrl(): ?string
    {
        return $this->dynamic_link_url;
    }

    /**
     * The schemes an external link may use. Links without a scheme are always allowed.
     */
    protected function dynamicLinkSchemes(): array
    {
        return ['http', 'https', 'mailto', 'tel'];
    }

    /**
     * Returns null for a url with a scheme that isn't allowed, e.g. `javascript:`, or a url that can't be parsed.
     */
    protected function safeUrl(?string $url): ?string
    {
        $scheme = rescue(fn () => Uri::of(trim((string) $url))->scheme(), false, report: false);

        return $scheme === null || in_array($scheme, $this->dynamicLinkSchemes(), true) ? $url : null;
    }
}
