<?php

namespace ClearanceRest\Exceptions;

/** Hiçbir çözücü isteği tipin yayınlanan fiyat aralığında karşılayamıyor (HTTP 503 `price_limit_exceeded`); hiçbir şey ücretlendirilmedi. Aynı istek kısa sürede başarılı olmayabilir. */
class PriceLimitExceededException extends ApiException
{
}
