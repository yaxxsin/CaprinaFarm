<?php

namespace App\Controllers\Account;

use App\Controllers\CaprinaBaseController;

class Farms extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('account/farms', 'Peternakan & Kandang', 'account');
    }
}
