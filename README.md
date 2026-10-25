# clearance-rest/sdk (PHP)

clearance.rest mikroservisleri (`captchas`, `emails`, `numbers`) ve projenin giden `webhooks` abonelikleri için resmi SDK'lar.
Bu repo iki bağımsız paket barındırır — aynı REST yüzeyini sarmalarlar, birbirine
bağımlı değildirler:

- **Node.js** — `node/`, npm paketi `@clearance-rest/sdk`
- **PHP** — `php/`, Composer paketi `clearance-rest/sdk`

---

## Ortak kavramlar

Her iki SDK da aynı servisleri, aynı auth ve timeout sözleşmesiyle sarar.

- **Servisler**: `captchas.resolve` (2captcha/capsolver/nonecap üzerinden, sağlayıcıdan
  bağımsız contract ile captcha çözümü), `emails.wait` + hesap/OAuth yönetimi, `numbers.wait` + geçici/kalıcı
  numara kiralama (Twilio, Hero SMS, mobile); numara ve e-posta hesabı **envanteri** (süzülebilir,
  cursor sayfalı liste, tekil okuma) ve projeye özel **metadata** (iyimser eşzamanlılık kontrolüyle);
  `webhooks` ile **giden webhook** abonelikleri ve imza doğrulaması.
- **Base URL**: varsayılan `https://api.clearance.rest/{captchas,emails,numbers,webhooks}`;
  `CLEARANCE_REST_{CAPTCHAS,EMAILS,NUMBERS,WEBHOOKS}_URL` ile (yerel bir Worker'a
  yönlendirmek için) ezilebilir.
- **Auth**: `CLEARANCE_REST_API_KEY` set edilirse her istekte `X-API-Key`
  header'ı olarak gönderilir; set edilmemişse header hiç eklenmez (servis 401 döner).
  Anahtar `cr_live_` önekli olup console.clearance.rest'te projenin detayında görünür.
- **Timeout**: her istek `X-Service-Timeout` (ms) header'ı taşır — servis bu süreyi
  aşarsa `status: 'timeout'` (captchas) / `{ success: false, error: 'timeout' }`
  (emails/numbers) ile HTTP 200 döner, SDK bunu bir `ChallengeTimeoutError`/
  `ChallengeTimeoutException`'a çevirir. İstemci tarafında da bağımsız bir üst sınır
  vardır (`timeout` + bir pay) — servis ölse ya da ağ sessizce düşse bile istek asla
  süresiz asılı kalmaz. **Otomatik retry yoktur.**
- **Hata hiyerarşisi** — her başarısız sonuç tipli bir hata fırlatır, belirsiz bir
  dönüş değeri (`null`, boş kod) asla vermez:

  | Sınıf | Ne zaman | Ek alanlar |
  |---|---|---|
  | Timeout | Sunucu ya da istemci deadline'ı doldu, beklenen şey hiç gelmedi | `waitedMs`, `jobId` |
  | Provider | Harici sağlayıcı (2captcha/capsolver/nonecap) hata döndürdü / çözemedi | `provider`, `providerCode` (sağlayıcının `error.code`'u) |
  | NoResult | İstek başarılı ama beklenen değer yok (kod çıkmadı / token yok) | — |
  | Request | Ağ, HTTP 4xx/5xx (captchas'ta contract ihlali: eksik/tanımsız alan, desteklenmeyen tip/sağlayıcı), geçersiz parametre, çağıran iptali | `status` |
  | Precondition (Request'in alt sınıfı) | Koşullu metadata güncellemesi reddedildi (HTTP 412): `ifMatch` sürümü güncel değil | `currentVersion` |

  Hepsi ortak bir taban sınıftan türer (Node: `ChallengeError`, PHP:
  `ChallengeException`) ve `service` (`captchas`/`emails`/`numbers`), `data` (ham
  yanıt gövdesi) taşır.
- **Esnek parametreler** (yalnızca Node): hem `camelCase` hem `snake_case` alan
  adlarını kabul eder. PHP tarafı named argument kullandığı için tek bir isimlendirme
  (camelCase) yeterlidir.

Her iki SDK da REST yüzeyinin aynı alt kümesini sarar: `captchas.resolve`;
`emails.wait/oauthStart/oauthResult/accounts/disconnect/listCloudflareDomains/addCloudflareAddress`; `numbers.wait/rent/
rentCheapest/release/list/countries/services/prices/availables/operators/resend/
claimToken/claimSocketUrl/downloadApkUrl`; envanter ve metadata: `numbers.search/iterate/get/
updateMetadata`, `emails.searchAccounts/iterateAccounts/getAccount/updateAccountMetadata`;
`webhooks.eventTypes/createEndpoint/listEndpoints/getEndpoint/updateEndpoint/deleteEndpoint/
rotateSecret/testEndpoint/listDeliveries/iterateDeliveries/getDelivery/retryDelivery` ve ağ
isteği yapmayan `webhooks.verifySignature/constructEvent`. Dış platformların çağırdığı webhook/
callback uçları (Twilio/Hero SMS/Gmail-Outlook push, mobile verify/me/*) istemciden çağrılmadığı
için SDK'larda yer almaz; `webhooks` servisi bunlardan farklı olarak projenin KENDİ URL'ine
yapılan giden teslimleri yönetir.

---

## PHP SDK

### Kurulum

Composer, `clearance-rest/sdk`'yı Packagist'te bulamaz — bu repoyu bir VCS reposu
olarak tanıtman gerekir:

```json
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/clearancerest/clearance-rest-sdk.git" }
  ],
  "require": {
    "clearance-rest/sdk": "^3.1"
  }
}
```

Repo private olduğu için GitHub erişimi tanımlaman gerekir:

```bash
composer config github-oauth.github.com <token>
composer require clearance-rest/sdk:^3.1
```

### Özellikler

- **Tek client, dört servis**: `$client->captchas`, `$client->emails`, `$client->numbers`, `$client->webhooks`.
- **Kesin deadline**: `X-Service-Timeout` header'ı + Guzzle `timeout`/`connect_timeout`
  (`timeout + graceMs`). Sunucu ölse ya da ağ sessizce düşse bile istek asla süresiz
  asılı kalmaz — `ChallengeTimeoutException` fırlatılır, otomatik retry yapılmaz.
- **Enjekte edilebilir HTTP client**: `Client`'a herhangi bir `GuzzleHttp\ClientInterface`
  verilebilir. Testlerde gerçek ağ isteği atmadan sahte yanıt döndürmek için Guzzle'ın
  kendi `MockHandler`'ını enjekte et (bkz. aşağıdaki "Testler" bölümü) — Laravel'in
  `Http::fake()`'i yalnızca `Http::get()/post()` gibi kendi metotlarından geçen istekleri
  yakalar, `Client`'a enjekte edilen ham bir Guzzle client'ı (ör. `Http::buildClient()`
  ile üretilse bile) YAKALAMAZ.
- **Env override**: parametre verilmezse `CLEARANCE_REST_API_KEY` ve
  `CLEARANCE_REST_{URL,CAPTCHAS_URL,EMAILS_URL,NUMBERS_URL,WEBHOOKS_URL}` ortam değişkenlerine düşer
  (Node SDK'sıyla aynı isimler).

**Inspector** (PHP): `INSPECTOR_URL` (ve `INSPECTOR_KEY`, `INSPECTOR_MAX_BODY_BYTES`) set edilmişse ya da
`new Client(inspector: new \InspectorRest\Inspector([...]))` verilirse her isteğin yaşam
döngüsü Node SDK'sıyla aynı event'ler ve `op` / provider label'larıyla `@inspector-rest/api`'ye bildirilir
(`service: clearance-rest-sdk`). Çağrı ağacına label eklemek için `InspectorRest\Labels::with([...], fn)`,
tüm isteklere sabit label için `new Client(labels: [...])`. Event'ler Guzzle middleware'i ile değil
`Transport` içinde üretilir (enjekte edilen `httpClient`'ın handler yığınına müdahale edilemez).
`Inspector` kuyruğu process kapanırken otomatik gönderilir; `$inspector->flush()` ile elle de gönderilebilir.

**Node SDK'sından farklar** (Node'a özgü, PHP'de karşılığı yok): `signal` (iptal) parametresi,
`resolveOutcome`/`stampRequestId`/`flush` yardımcıları, `observer` ve `createClient`'ın `adapter`
enjeksiyonu. Transport enjeksiyonunun PHP karşılığı zaten vardır: `httpClient`
(`GuzzleHttp\ClientInterface`). Yeni servis metodlarının tamamı iki SDK'da eşit kapsamdadır.

### Kullanım

```php
use ClearanceRest\Client;

$client = new Client(apiKey: 'cr_live_...');
// ya da: env CLEARANCE_REST_API_KEY set edilmişse hiç parametre vermeden
// $client = new Client();
```

#### Captchas: `resolve`

```php
$solution = $client->captchas->resolve(
    captchaType: 'turnstile',
    params: [ 'websiteUrl' => 'https://target.example/login', 'websiteKey' => '0x4AAAAAAA...' ],
    captchaProvider: 'capsolver', // opsiyonel: o tip için varsayılanı (projenin, yoksa global) ezer
    timeout: 30_000,
);

echo \ClearanceRest\Services\Captchas::solutionValue($solution); // token (image_to_text'te text); yapısal çözümlerde null
// $solution = [ 'jobId' => ..., 'captcha_type' => 'turnstile', 'captcha_provider' => 'capsolver', 'status' => 'solved', 'solution' => [ 'token' => ... ] ]
```

`params` tipe özel contract alanlarıdır (camelCase ya da snake_case; bkz. captchas `API.md`).
`solutionValue` yalnızca `solution.token ?? solution.text` verir; yapısal çözümlerde
(`geetest_*`, cookie üreten tipler, `coordinates`) `$solution['solution']`'ı doğrudan okuyun.

Başarısız her sonuçta tipli bir exception **fırlatır**: süre dolarsa
`ChallengeTimeoutException`, sağlayıcı çözemezse `ChallengeProviderException`, yanıtta
`solution` yoksa `ChallengeNoResultException`, contract ihlalinde (HTTP 400)
`ChallengeRequestException`.

#### Emails: `wait` ve hesap/OAuth yönetimi

```php
$email = $client->emails->wait(
    emailAccount: 'kullanici@domain.com',
    matchRegex: 'Doğrulama',
    codeRegex: '\d{6}',
    timeout: 45_000,
);
echo $email['code'];

// Gmail/Outlook bağlama akışı
$authorizeUrl = $client->emails->oauthStart('gmail', 'https://panel.example/callback', 'opak-durum-degeri')['authorize_url'];
$result = $client->emails->oauthResult('gmail', $token);
$accounts = $client->emails->accounts('gmail')['accounts'];

try {
    $client->emails->disconnect('gmail', 'a@b.com');
} catch (\ClearanceRest\Exceptions\ChallengeRequestException $e) {
    if ($e->getStatus() !== 404) throw $e; // 404 = zaten bağlı değildi, idempotent kabul et
}

// Projeye atanmış Cloudflare hesabının alan adları (hesap atanmamışsa boş liste)
$domains = $client->emails->listCloudflareDomains()['domains'];

// Cloudflare Email Routing adresi: alan adı projenin cloudflare hesabında tanımlı olmalı,
// adres zaten kayıtlıysa servis 409 döner. Kaldırmak için `disconnect('cloudflare', ...)`.
$account = $client->emails->addCloudflareAddress('inbox@example.com')['account'];
$client->emails->disconnect('cloudflare', 'inbox@example.com');
```

#### Numbers: `wait` / `rent` / `release` / `list`

```php
$number = $client->numbers->rent(service: 'tg', country: 6, maxPrice: 0.3, timeout: 15_000)['number'];

$sms = $client->numbers->wait(number: $number['phoneNumber'], codeRegex: '\d{4,6}', timeout: 120_000);

$client->numbers->release(sid: $number['sid']);

$numbers = $client->numbers->list(sync: true)['numbers'];

// Twilio
$client->numbers->rent(numberProvider: 'twilio', phoneNumbers: ['+14155550100']);
$client->numbers->availables(country: 'US', sms: true);
```

#### Numbers: referans veri + Hero SMS/mobile

```php
$countries = $client->numbers->countries()['countries'];               // numberProvider: 'herosms'
$services  = $client->numbers->services(country: 6)['services'];
$prices    = $client->numbers->prices(country: 6, service: 'afp')['prices'];
$operators = $client->numbers->operators(country: 6)['operators'];

$cheapest = $client->numbers->rentCheapest(service: 'tg', country: 6); // { success, number }

$client->numbers->resend(sid: $number['sid']); // Hero SMS'ten SMS'i tekrar iste

$claim = $client->numbers->claimToken(label: 'agency-1'); // { token, expires_at, qr_payload }
// 60 sn'lik tek kullanımlık bilet alır (HTTP isteği yapar); URL API anahtarını taşımaz, tarayıcıya verilebilir
$socketUrl = $client->numbers->claimSocketUrl(label: 'agency-1'); // wss://...?mobile_claim_ticket=...
$apkUrl = $client->numbers->downloadApkUrl(); // auth gerektirmez, HTTP isteği yapmaz
```

#### Numbers ve Emails: envanter, listeleme ve metadata

`numbers->list()` her çağrıda tüm envanteri döner. Envanterin **tek doğruluk kaynağı clearance.rest**
olacaksa kaynakları süzerek listeleyin; her öğe durumunu, provider'ını ve projenin kendi **metadata**'sını
(serbest JSON) taşır. Alan adları snake_case'tir (Node SDK'sıyla aynı kapsam ve sözleşme).

```php
use ClearanceRest\Exceptions\ChallengePreconditionException;

// Süz + sayfala: yanıt ['items' => [...], 'next_cursor' => ?string]
$page = $client->numbers->search(
    status: ['ACTIVE', 'OFFLINE'],
    numberProvider: 'mobile',
    capability: 'sms',
    metadata: ['owner_id' => 'org_42'],   // metadata.owner_id=org_42 (string eşitliği)
    metadataAbsent: 'owner_id',           // bu anahtarı taşımayanlar
    limit: 50,
);

// Tüm sayfaları öğe öğe dolaş (cursor'ı SDK yönetir): Generator
foreach ($client->numbers->iterate(status: 'ACTIVE') as $item) {
    echo $item['id'], ' ', $item['phone_number'], ' ', $item['status'], PHP_EOL;
}

$item = $client->numbers->get('c1aaeac1-...')['item']; // $item['version'] metadata sürümüdür

// Metadata: JSON Merge Patch — verilen anahtarlar birleşir, null silinir. ifMatch ile iyimser
// eşzamanlılık: iki istemci aynı kaynağı yarışarak atamaya çalışırsa biri 412 alır.
try {
    $client->numbers->updateMetadata($item['id'], ['owner_id' => 'org_43'], ifMatch: $item['version']);
} catch (ChallengePreconditionException $e) {
    $current = $e->getCurrentVersion(); // başkası değiştirdi
}

// E-posta hesapları: tüm provider'lar (gmail, outlook, cloudflare) tek listede
$accounts = $client->emails->searchAccounts(status: 'REAUTH_REQUIRED', emailProvider: ['gmail', 'outlook'])['accounts'];
$account = $client->emails->getAccount('kullanici@gmail.com')['account'];
$client->emails->updateAccountMetadata($account['email'], ['owner_id' => 'org_42'], ifMatch: $account['version']);
foreach ($client->emails->iterateAccounts(status: 'CONNECTED') as $a) { /* ... */ }
```

Metadata projeye özeldir: numara başka projeye taşınınca ya da hesap başka projeye atanınca yeni projede
boş başlar. Mevcut `emails->accounts($emailProvider)` provider başına liste olarak aynen çalışır.

#### Webhooks: giden olay abonelikleri

Numara ve e-posta olaylarını polling yerine projenizin URL'ine imzalı HTTP POST olarak alın (olay kataloğu
ve payload'lar: `@clearance-rest/core` `API.md`). Teslim en az bir kez ve sırasızdır; tekrarı `event['id']` ile
ayıklayın.

```php
$endpoint = $client->webhooks->createEndpoint(
    url: 'https://app.example.com/clearance/webhook',
    eventTypes: ['number.*', 'email_account.*', 'number.sms_received'], // `*` opt-in olayları kapsamaz
)['endpoint'];
$secret = $endpoint['secret']; // whsec_...  yalnızca burada ve rotateSecret'ta döner

$client->webhooks->testEndpoint($endpoint['id']);
foreach ($client->webhooks->iterateDeliveries($endpoint['id'], status: 'failed') as $d) {
    $client->webhooks->retryDelivery($d['id']);
}
```

Alıcı tarafta **ham gövdeyi ayrıştırmadan** imzayı doğrulayın (HMAC-SHA256, 5 dakika tolerans). Doğrulama ağ
isteği yapmaz, statiktir:

```php
use ClearanceRest\Services\Webhooks;

// Laravel controller
$event = Webhooks::constructEvent($request->getContent(), $request->headers->all(), config('services.clearance_rest.webhook_secret'));
// geçersizse ChallengeRequestException; ya da yalnızca bool: Webhooks::verifySignature($raw, $headers, $secret)
if ($event['type'] === 'number.assigned') { /* $event['data']['number']['id'] ... */ }
```

### PHP hata hiyerarşisi

| Sınıf | Ne zaman | Ek getter'lar |
|---|---|---|
| `ChallengeTimeoutException` | Sunucu ya da istemci deadline'ı doldu | `getWaitedMs()`, `getJobId()` |
| `ChallengeProviderException` | Harici sağlayıcı hata döndürdü / çözemedi | `getProvider()`, `getProviderCode()` |
| `ChallengeNoResultException` | İstek başarılı ama beklenen değer yok | — |
| `ChallengeRequestException` | Ağ, HTTP 4xx/5xx, geçersiz parametre | `getStatus()` |
| `ChallengePreconditionException` (Request'in alt sınıfı) | Koşullu metadata güncellemesi reddedildi (HTTP 412): `ifMatch` sürümü güncel değil | `getCurrentVersion()` |

Hepsi `ClearanceRest\Exceptions\ChallengeException`'dan türer; `getService()` ve
`getData()` (ham yanıt gövdesi) her sınıfta ortaktır.

```php
use ClearanceRest\Exceptions\{ChallengeException, ChallengeTimeoutException, ChallengeNoResultException};

try {
    $email = $client->emails->wait(emailAccount: 'test@example.com', codeRegex: '\d{6}', timeout: 5_000);
    use($email['code']);
} catch (ChallengeTimeoutException $e) {
    handleTimeout($e->getWaitedMs());
} catch (ChallengeNoResultException $e) {
    handleNoCode();
} catch (ChallengeException $e) {
    handleServiceError($e); // şemsiye
}
```

### Testler

```bash
composer install
composer test    # vendor/bin/phpunit
```

`php/tests` gerçek ağ isteği atmaz — Guzzle `MockHandler` ile `Client`'a enjekte
edilen sahte bir HTTP client kullanır.

Bu SDK'yı kullanan bir uygulamanın (ör. Laravel) kendi testlerinde de aynı desen
izlenmeli — `Http::fake()` DEĞİL, çünkü o yalnızca Laravel'in kendi `Http::get()/
post()` çağrılarını yakalar, `Client`'a enjekte edilen ham Guzzle client'ını görmez:

```php
use ClearanceRest\Client;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

$mock = new MockHandler([
    new Response(200, [], json_encode(['success' => true, 'prices' => [/* ... */]])),
    new Response(200, [], json_encode(['success' => true, 'number' => [/* ... */]])),
]);

$client = new Client(
    apiKey: 'test-key',
    httpClient: new GuzzleClient(['handler' => HandlerStack::create($mock)]),
);

// Laravel'de: `$this->app->instance(Client::class, $client);` ile container'a bağla,
// AppServiceProvider'daki gerçek `bind` çözümlemesini test sırasında ezer.
```

`MockHandler` istekleri sıraya konuldukları KATI sırayla tüketir (URL eşleştirmesi
yapmaz) — bir test senaryosunun hangi sırayla hangi uç noktalara gideceğini bilmek
gerekir.

---

## Geliştirme

```bash
npm install && npm test   # Node testleri (node/test)
composer install && composer test   # PHP testleri (php/tests)
```
