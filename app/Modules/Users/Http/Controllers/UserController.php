<?php

namespace App\Modules\Users\Http\Controllers;

use App\Http\Controllers\Controller;

class UserController extends Controller
{
    public function index()
    {
        return response()->json(['message' => 'Hello from UserController!']);
    }
}
