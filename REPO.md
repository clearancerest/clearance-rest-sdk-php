# clearance-rest-sdk-php

**Durum:** Geliştirme aşamasında  
**Tür:** Bağımsız kütüphane / ürün

clearance.rest için PHP SDK'sı (Composer paketi `clearance-rest/sdk`). Node SDK'sı (`clearance-rest-sdk-node`) ile aynı REST yüzeyini, aynı auth (`X-API-Key`) ve timeout (`X-Service-Timeout`) sözleşmesini sunar; iki SDK her zaman eşit kapsamda kalır. Ayrıntılar: `README.md`.

## Komutlar

- `composer install`
- `vendor/bin/phpunit`

## Bağımlılıklar

SDK'nın dışa açık API'si değişirse `clearance-rest-sdk-node` ve `clearance-rest-docs` içindeki SDK sayfaları da güncellenir.
