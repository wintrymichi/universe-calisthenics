<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Pulisce l'HTML prodotto dall'editor: restano solo paragrafi, grassetto, corsivo, elenchi,
 * titoletti, citazioni e link sicuri. Script, stili, attributi on* e iframe vengono tolti.
 */
final class HtmlSanitizer
{
    private SymfonyHtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('strong')
            ->allowElement('em')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('blockquote')
            ->allowElement('a', ['href'])
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(40000);

        $this->sanitizer = new SymfonyHtmlSanitizer($config);
    }

    public function clean(string $html): string
    {
        $clean = trim($this->sanitizer->sanitize($html));

        // Un editor vuoto produce comunque "<p></p>": senza testo il campo è vuoto.
        return trim(html_entity_decode(strip_tags($clean))) === '' ? '' : $clean;
    }
}
