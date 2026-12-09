<?php

namespace App\Controllers\Dashboard;

use App\Controllers\CaprinaBaseController;

class Home extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('dashboard/home', 'Beranda', 'dashboard');
    }
}
