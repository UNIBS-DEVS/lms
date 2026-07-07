<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HelpController extends Controller
{
    public function adminHelp()
    {
        return view('help.admin');
    }

    public function customerHelp()
    {
        return view('help.customer');
    }

    public function learnerHelp()
    {
        return view('help.learner');
    }

    public function trainerHelp()
    {
        return view('help.trainer');
    }
}
