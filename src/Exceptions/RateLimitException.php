<?php

namespace ClearanceRest\Exceptions;

/** Çok fazla istek (HTTP 429 `rate_limited`). */
class RateLimitException extends ApiException
{
}
