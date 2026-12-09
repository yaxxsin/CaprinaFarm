<?php

namespace App\Controllers\Account;

use App\Controllers\CaprinaBaseController;

class Users extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('account/users', 'Pengguna', 'account');
    }
}
