<?php

namespace ClearanceRest\Exceptions;

/** Şu an hizmet verecek çözücü ya da numara kaynağı yok (HTTP 503 `provider_unavailable`, `supply_unavailable`); kısa süre sonra yeniden denenebilir. */
class ProviderUnavailableException extends ApiException
{
}
