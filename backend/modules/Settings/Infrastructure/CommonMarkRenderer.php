<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use League\CommonMark\CommonMarkConverter;
use Modules\Settings\Application\MarkdownRenderer;

/** league/commonmark with raw HTML escaped and unsafe links (javascript:, vbscript:, file:, most data:) dropped (ADR 027). */
final class CommonMarkRenderer implements MarkdownRenderer
{
    private ?CommonMarkConverter $converter = null;

    public function toHtml(string $markdown): string
    {
        $this->converter ??= new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);

        return $this->converter->convert($markdown)->getContent();
    }
}
