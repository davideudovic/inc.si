<?php
declare(strict_types=1);

namespace App\Http\Controllers;

/** The answer of an API request run through ApiController::call() (used by the MCP server). */
final class ApiResult extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly array $data)
    {
        parent::__construct('api result', $status);
    }
}
