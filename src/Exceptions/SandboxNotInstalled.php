<?php

namespace SextaNet\LaravelOneclick\Exceptions;

use Exception;

class SandboxNotInstalled extends Exception
{
    public $message = 'Install sextanet/transbank-sandbox as a dev dependency to use fakeSandbox().';
}
