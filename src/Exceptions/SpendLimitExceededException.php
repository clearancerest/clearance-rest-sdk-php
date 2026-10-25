<?php

namespace ClearanceRest\Exceptions;

/** İşlem projenin günlük ya da aylık harcama limitini aşardı (HTTP 402 `spend_limit_exceeded`). */
class SpendLimitExceededException extends ApiException
{
}
