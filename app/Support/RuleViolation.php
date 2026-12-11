<?php

namespace App\Support;

use Exception;

// A business rule said no ("this trip was already dispatched"). The message is shown to the person.
// Deliberately not a RuntimeException: a database error is one, and its SQL must never reach a screen.
class RuleViolation extends Exception
{
}
