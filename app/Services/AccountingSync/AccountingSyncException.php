<?php

namespace App\Services\AccountingSync;

use RuntimeException;

/** A problem talking to accounting software, worded for the admin who has to fix it. */
class AccountingSyncException extends RuntimeException {}
