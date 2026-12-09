<?php

namespace App\Controllers\Feeding;

use App\Controllers\CaprinaBaseController;

class Feedings extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('feeding/feedings', 'Pakan', 'feeding');
    }
}
