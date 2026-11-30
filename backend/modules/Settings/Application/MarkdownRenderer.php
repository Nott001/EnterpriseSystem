<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** Renders notice Markdown to HTML that is safe to insert (raw HTML escaped, unsafe links dropped). */
interface MarkdownRenderer
{
    public function toHtml(string $markdown): string;
}
