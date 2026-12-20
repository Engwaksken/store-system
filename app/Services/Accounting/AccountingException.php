<?php

namespace App\Services\Accounting;

use RuntimeException;

/** The accounting package refused a request or could not be reached. The message is shown to the admin. */
class AccountingException extends RuntimeException {}
