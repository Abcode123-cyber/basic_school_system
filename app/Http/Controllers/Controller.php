<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Support\CurrentSchool;

abstract class Controller
{
    protected function school(): School
    {
        return app(CurrentSchool::class)->school;
    }
}
