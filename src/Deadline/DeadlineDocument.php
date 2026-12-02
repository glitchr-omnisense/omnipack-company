<?php

namespace Base\Company\Deadline;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One document of a deadline, a button on its page: its label - words, a translation key naming its domain
 * ('@estate.tax.worksheet', as the back office's action labels) or a TranslatableInterface (new TranslatableMessage(
 * 'tax.worksheet', ['year' => 2026], 'estate')) -, the address it opens and its Font Awesome icon.
 */
final readonly class DeadlineDocument
{
    public function __construct(
        public TranslatableInterface|string $label,
        public string $url,
        public string $icon = 'fa-solid fa-file-lines',
    ) {
    }
}
