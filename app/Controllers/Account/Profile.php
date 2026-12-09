<?php

namespace App\Controllers\Account;

use App\Controllers\CaprinaBaseController;

class Profile extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('account/profile', 'Akun / Profil', 'account');
    }
}
