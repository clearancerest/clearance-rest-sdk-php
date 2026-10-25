<?php

namespace ClearanceRest\Exceptions;

/**
 * Bekleme uçlarında (`numbers->waitForSms`, `emails->wait`) süre doldu, eşleşen SMS ya da
 * e-posta gelmedi. API bunu HTTP 200 + `{ success: false, error: { code: "wait_timeout" } }`
 * olarak döndürür; SDK hata olarak fırlatır, çağıran süreyi uzatıp yeniden bekleyebilir.
 */
class WaitTimeoutException extends ApiException
{
}
