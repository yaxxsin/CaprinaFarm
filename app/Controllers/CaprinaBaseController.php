<?php

namespace App\Controllers;

/**
 * Induk controller halaman web (PWA). Halaman hanya kerangka: data diambil di browser
 * lewat /api/v1 + IndexedDB, sehingga halaman bisa di-cache Service Worker dan dibuka offline.
 * Login dan hak akses halaman dicek di browser (shell.js); API tetap mengecek di server.
 */
abstract class CaprinaBaseController extends BaseController
{
    /**
     * @param string $folder Folder view di app/Views/app, berisi main.php dan script.php
     * @param string $menu   Kunci menu sidebar yang aktif
     */
    protected function page(string $folder, string $title, string $menu): string
    {
        return view("app/{$folder}/main", [
            'title'     => $title,
            'menu'      => $menu,
            'includeJs' => "app/{$folder}/script",
        ]);
    }
}
