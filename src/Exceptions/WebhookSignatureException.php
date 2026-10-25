<?php

namespace ClearanceRest\Exceptions;

/** Gelen webhook'un imzası ya da gövdesi geçersiz (`Webhooks::constructEvent`). */
class WebhookSignatureException extends ClearanceRestException
{
}
