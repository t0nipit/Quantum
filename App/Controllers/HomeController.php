<?php

namespace App\Controllers;

use Quantum\Http\Request;
use Quantum\Http\Response;

class HomeController
{
    /**
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        $r = new Response();
        $r->write('HomeController says hello. Path: ' . $request->path);
        return $r;
    }

    /**
     * @param string $id
     * @return string
     */
    public function show($id)
    {
        return "Showing entity with id {$id}";
    }
}