<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HaloController extends Controller
{
    public function index ()
    {
        $nama = 'Gilbert';
        
        return view('halo', ['nama' => $nama]);
    }
}
