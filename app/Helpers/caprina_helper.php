<?php

if (! function_exists('icon')) {
    /**
     * Ikon SVG dari sprite public/assets/images/icons.svg (sama dengan icon() di ui.js).
     */
    function icon(string $name): string
    {
        $href = base_url('assets/images/icons.svg') . '#' . esc($name, 'attr');

        return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="' . $href . '"/></svg>';
    }
}

if (! function_exists('asset')) {
    /**
     * URL aset di public/assets, misalnya asset('js/core/shell.js').
     */
    function asset(string $path): string
    {
        return base_url('assets/' . ltrim($path, '/'));
    }
}
