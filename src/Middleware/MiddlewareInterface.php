<?php
namespace Quantum\Middleware;

use Quantum\Http\Request;
use Quantum\Http\Response;

/**
 * Interface MiddlewareInterface
 * @package Quantum\Middleware
 */
interface MiddlewareInterface
{
    /**
     * @param Request $request
     * @param callable $next function(Request): Response
     * @return Response
     */
    public function handle(Request $request, callable $next): Response;
}