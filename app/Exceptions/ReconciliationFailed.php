<?php

namespace App\Exceptions;

use RuntimeException;

/** The nightly books check found differences; the message names the failed checks and records (cms:reconcile --alert). */
class ReconciliationFailed extends RuntimeException {}
