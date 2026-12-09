<?php

namespace App\Controllers\Livestock;

use App\Controllers\CaprinaBaseController;

// ID ternak dibaca dari query (?id=) oleh skrip halaman, agar satu kerangka halaman bisa di-cache Service Worker.
class Animals extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('livestock/animals', 'Data Ternak', 'livestock');
    }

    public function detail(): string
    {
        return $this->page('livestock/detail', 'Detail Ternak', 'livestock');
    }

    public function register(): string
    {
        return $this->page('livestock/register', 'Registrasi Ternak', 'livestock');
    }
}
