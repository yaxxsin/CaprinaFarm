<?php

namespace App\Controllers\Login;

use App\Controllers\BaseController;

class Login extends BaseController
{
    public function index(): string
    {
        return view('login/main', ['title' => 'Masuk', 'includeJs' => 'login/script']);
    }
}
