# clearance-rest-sdk-php

**Durum:** Yayında  
**Tür:** Bağımsız kütüphane / ürün  
**Yayın:** Packagist (`clearance-rest/sdk`)

clearance.rest için PHP SDK'sı (Composer paketi `clearance-rest/sdk`, PHP ^8.2, Guzzle, PSR-4 `ClearanceRest\`). Node SDK'sı (`clearance-rest-sdk-node`) ile aynı REST yüzeyini, aynı auth (`X-API-Key`), `X-Client` ve `X-Service-Timeout` sözleşmesini sunar; iki SDK her zaman eşit kapsamda kalır. Kullanım: `README.md`.

## Yapı

- `src/Client.php`: seçenekler (`api_key`, `base_url`, `headers`, `timeout`, `request_timeout`, `grace_ms`, `http_client`, `inspector`, `labels`), ortam değişkenleri (`CLEARANCE_REST_API_KEY`, `CLEARANCE_REST_BASE_URL`) ve servis nesneleri.
- `src/Transport.php`: başlıklar, süre sınırları, yanıt çözümleme, inspector olayları. `X-Service-Timeout` yalnızca bekleyen uçlarda (`numbers->waitForSms`, `emails->wait`, `captchas->resolve`) gönderilir.
- `src/ErrorFactory.php`: hata zarfı / HTTP durumu -> `src/Exceptions/*`. Önce `error.code`, sonra HTTP durumu belirleyicidir.
- `src/Services/*`: `Numbers`, `Emails`, `Captchas`, `Webhooks`, `Account`. Metod adları uç yollarından türer (`/numbers/items/{id}/release` -> `releaseItem`); inspector `op` label'ı `<servis>.<metod_snake_case>`.
- `src/Query.php`: CSV, metadata filtresi, `If-Match`, sayfalama (`next_cursor`) yardımcıları.
- Kapsam: müşteriye açık REST yüzeyi; cihaz numarası bağlama uçları (`numbers->deviceClaim`: `POST /numbers/device/claim/rest`, `numbers->deviceClaimTicket`: `POST /numbers/device/claim/ticket`) dahildir.
- Kapsam dışı: Android uygulamasının kullandığı cihaz uçları (`/numbers/device/verify/*`, `/numbers/device/me/*`, `/numbers/device/sms`, `/numbers/device/download_apk`), tarayıcının açtığı bağlama WebSocket'i (`/numbers/device/claim/socket`), link sayfasının kullandığı herkese açık yetkilendirme linki uçları (`/emails/auth-links/public/*`) ve `/health`.

## Davranış Kararları

- Bekleme uçlarında zaman aşımı HTTP 200 + `{ success: false, error: { code: "wait_timeout" } }` döner; SDK bunu `WaitTimeoutException` olarak fırlatır (`null` döndürmez).
- Captcha `resolve` kendi `status` alanını (`solved` / `failed` / `timeout`) kullanır ve istisna fırlatmaz; yalnızca HTTP hataları ve `success: false` zarfları fırlatır.
- Inspector isteğe bağlıdır ve yapısal olarak kullanılır (`onRequest`, `onResponse`, `onBody`, `onError`, `onSettled`); paket `inspector-rest/sdk`'ya bağımlı değildir, `composer.json`'da yalnızca `suggest`'tedir. Paket kuruluysa `Labels::current()` ve istek kimliği üretici kullanılır.
- Webhook imzası `clearance-rest-core` ile aynı biçimdedir (`v1=` + hex(HMAC-SHA256(secret, `"<timestamp>.<ham gövde>"`))); testteki vektör core testinden alınmıştır.

## Komutlar

- `composer install`
- `composer test` (`phpunit`)

## Bağımlılıklar

SDK'nın dışa açık API'si değişirse `clearance-rest-sdk-node` ve `clearance-rest-docs` içindeki SDK sayfaları da güncellenir; tüketicileri `updeps graph` ile bulunur. Public API ucu değişince bu SDK'nın ilgili servis sınıfı ve testi güncellenir.

## Yayın

- Paket Packagist'te yayındadır; sürüm git tag'inden gelir (`composer.json`'da `version` yoktur). Sürümler semver'e göre artırılır, her sürüm `CHANGELOG.md`'ye `## [x.y.z] - tarih` başlığıyla yazılır. Kırıcı değişiklik yeni bir major sürümle çıkar.
- Yayın `.github/workflows/publish.yml` ile yapılır (yalnızca elle: `gh workflow run publish.yml --ref main`): `CHANGELOG.md`'nin en üstteki sürümü için tag yoksa testler, `v<sürüm>` tag'i ve GitHub Release oluşturulur, Packagist'e güncelleme bildirilir (`PACKAGIST_USERNAME`, `PACKAGIST_TOKEN` secret'ları).
- Akış: `CHANGELOG.md`'ye yeni sürüm başlığı eklenir, commit + push, iş akışı çalıştırılır, Packagist sayfasıyla doğrulanır. Projenin `/deploy` skill'i bunu yapar.
