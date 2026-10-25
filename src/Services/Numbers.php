<?php

namespace ClearanceRest\Services;

use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Exceptions\Internal\WaitNoCodeException;
use ClearanceRest\Query;
use ClearanceRest\Transport;

final class Numbers
{
	public function __construct(
		private readonly Transport $transport,
		private readonly string $baseUrl,
	) {
	}

	/**
	 * Belirtilen numaraya SMS gelene kadar senkron olarak bekler.
	 *
	 * Süre dolarsa `ChallengeTimeoutException` fırlatır. Bir `codeRegex` verildiyse ve
	 * eşleşen SMS'ten kod çıkarılamadıysa `ChallengeNoResultException` fırlatır
	 * (`requireCode: false` ile kapatılabilir).
	 *
	 * @param string $number SMS'in bekleneceği alıcı numara (E.164, örn. +905321112233) (Zorunlu)
	 * @param int $timestamp bu andan sonra gelen SMS'ler dikkate alınır (ms veya saniye)
	 * @param string|null $sender yalnızca bu göndericiden gelen SMS'ler beklenir
	 * @param string|null $matchRegex SMS içeriği filtresi
	 * @param string|null $codeRegex SMS içeriğinden kod çıkarma regex'i
	 * @param bool $requireCode `codeRegex` verildiyse kod zorunlu mu
	 * @return array<string, mixed>
	 */
	public function wait(
		string $number,
		int $timestamp = 0,
		?string $sender = null,
		?string $matchRegex = null,
		?string $codeRegex = null,
		bool $requireCode = true,
		?int $timeout = null,
	): array {
		$params = array_filter([
			'number' => $number,
			'timestamp' => $timestamp,
			'sender' => $sender,
			'match_regex' => $matchRegex,
			'code_regex' => $codeRegex,
		], static fn ($v) => $v !== null);

		$url = Transport::buildUrl($this->baseUrl, '/sms/wait', $params);

		$needCode = $codeRegex !== null && $requireCode;

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.wait' ],
			'rules' => $needCode
				? [
					[ static fn ($d) => $d === null || ($d['code'] ?? null) === null || $d['code'] === '', WaitNoCodeException::class ],
					[ static fn () => true, 'ok' ],
				]
				: null,
		]);
	}

	/**
	 * Bir veya birden fazla numara kiralar (`POST /providers/{number_provider}/rent`).
	 *
	 * Twilio ile herosms'in kiralama parametreleri farklıdır — bu metot herosms'e
	 * göre şekillenir (varsayılan `numberProvider: 'herosms'`). Twilio için
	 * `numberProvider: 'twilio', phoneNumbers: [...]` geçilebilir.
	 *
	 * @param string $numberProvider
	 * @param string|null $service herosms servis kodu (ör. 'tg' = Telegram) (herosms'te zorunlu)
	 * @param int|string|null $country herosms sayısal ülke id'si (herosms'te zorunlu)
	 * @param int|null $quantity kaç numara (1-20); verilirse yanıt her zaman `numbers[]`
	 * @param float|null $maxPrice aktivasyon başına üst fiyat
	 * @param string|null $operator operatör filtresi
	 * @param string|null $phoneException hariç tutulacak numara önekleri
	 * @param string|array<int, string>|null $phoneNumbers twilio için E.164 numara(lar)
	 * @param string|null $phoneNumber twilio için tek bir E.164 numara
	 * @return array<string, mixed>
	 */
	public function rent(
		string $numberProvider = 'herosms',
		?string $service = null,
		int|string|null $country = null,
		?int $quantity = null,
		?float $maxPrice = null,
		?string $operator = null,
		?string $phoneException = null,
		string|array|null $phoneNumbers = null,
		?string $phoneNumber = null,
		?int $timeout = null,
	): array {
		$body = array_filter([
			'service' => $service,
			'country' => $country,
			'quantity' => $quantity,
			'max_price' => $maxPrice,
			'operator' => $operator,
			'phone_exception' => $phoneException,
			'phone_numbers' => $phoneNumbers,
			'phone_number' => $phoneNumber,
		], static fn ($v) => $v !== null && $v !== '');

		if ($numberProvider === 'herosms') {
			if (empty($body['service'])) {
				throw new ChallengeRequestException('service is required.', service: 'numbers');
			}
			if (!isset($body['country']) || $body['country'] === '') {
				throw new ChallengeRequestException('country is required.', service: 'numbers');
			}
		}

		$url = Transport::buildUrl($this->baseUrl, "/providers/{$numberProvider}/rent");

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => $body,
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.rent', 'number_provider' => $numberProvider ],
			'meta' => [ 'number_provider' => $numberProvider ],
		]);
	}

	/**
	 * Bir numarayı serbest bırakır (`POST /release`). Provider satırdan
	 * otomatik belirlenir — herosms'te SMS geldiyse aktivasyon tamamlanır,
	 * gelmediyse iptal edilip bakiye iade edilir.
	 *
	 * @param string $sid `numbers/list` cevabındaki `sid` (Twilio'nun providerSid'i de kabul edilir) (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function release(string $sid, ?int $timeout = null): array
	{
		$url = Transport::buildUrl($this->baseUrl, '/release');

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => [ 'sid' => $sid ],
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.release' ],
		]);
	}

	/**
	 * Projeye ait tüm numaraları listeler (`GET /list`). Her satırda
	 * `number_provider` alanı vardır (`twilio` / `mobile` / `herosms`).
	 *
	 * @param bool $sync `true` ise önce Twilio + Hero SMS ile uzlaşır ve sahipsiz Twilio numaralarını varsayılan projeye atar (yazma yan etkisi)
	 * @return array<string, mixed>
	 */
	public function list(bool $sync = false, ?int $timeout = null): array
	{
		$params = $sync ? [ 'sync' => 'true' ] : [];
		$url = Transport::buildUrl($this->baseUrl, '/list', $params);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.list' ],
		]);
	}

	/**
	 * Provider'ın desteklediği ülkeleri listeler (`GET /providers/{number_provider}/countries`).
	 *
	 * @return array<string, mixed>
	 */
	public function countries(string $numberProvider = 'herosms', ?int $timeout = null): array
	{
		$url = Transport::buildUrl($this->baseUrl, "/providers/{$numberProvider}/countries");

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.countries', 'number_provider' => $numberProvider ],
			'meta' => [ 'number_provider' => $numberProvider ],
		]);
	}

	/**
	 * herosms servis kodlarını listeler (`GET /providers/herosms/services`).
	 *
	 * @param int|string|null $country o ülkede sunulan servislerle sınırla
	 * @return array<string, mixed>
	 */
	public function services(string $numberProvider = 'herosms', int|string|null $country = null, ?int $timeout = null): array
	{
		$params = $country !== null ? [ 'country' => $country ] : [];
		$url = Transport::buildUrl($this->baseUrl, "/providers/{$numberProvider}/services", $params);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.services', 'number_provider' => $numberProvider ],
			'meta' => [ 'number_provider' => $numberProvider ],
		]);
	}

	/**
	 * Bir ülke + servis için fiyat/stok (`GET /providers/herosms/prices`).
	 *
	 * @param int|string $country herosms sayısal ülke id'si (Zorunlu)
	 * @param string $service herosms servis kodu (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function prices(int|string $country, string $service, string $numberProvider = 'herosms', ?int $timeout = null): array
	{
		if ($country === '' || $service === '') {
			throw new ChallengeRequestException('country and service are required.', service: 'numbers');
		}

		$url = Transport::buildUrl($this->baseUrl, "/providers/{$numberProvider}/prices", [ 'country' => $country, 'service' => $service ]);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.prices', 'number_provider' => $numberProvider ],
			'meta' => [ 'number_provider' => $numberProvider ],
		]);
	}

	/**
	 * `prices()` + `rent()` adımlarını tek çağrıda birleştirir: bir ülke+servis
	 * için önce stok var mı bakar, varsa numarayı kiralar.
	 *
	 * `rent()`'e `maxPrice` GEÇİRMEZ — doğru üst fiyatı bulma işi SDK'da değil,
	 * numbers servisinde merkezi olarak yapılıyor (bkz. clearance-rest-numbers
	 * `providers/herosms.js` `requestNumber`); `maxPrice` atlanınca worker devreye girer.
	 *
	 * @param string $service herosms servis kodu (ör. 'tg' = Telegram) (Zorunlu)
	 * @param int|string $country herosms sayısal ülke id'si (Zorunlu)
	 * @return array<string, mixed> rent()'in döndürdüğü ile aynı şekil (`{ success, number }`)
	 */
	public function rentCheapest(
		string $service,
		int|string $country,
		string $numberProvider = 'herosms',
		?string $operator = null,
		?string $phoneException = null,
		?int $timeout = null,
	): array {
		$priceResponse = $this->prices(country: $country, service: $service, numberProvider: $numberProvider, timeout: $timeout);
		$price = $priceResponse['prices'] ?? null;

		if (empty($price) || empty($price['count'])) {
			throw new ChallengeRequestException('No numbers in stock for this country/service.', service: 'numbers', data: $price);
		}

		return $this->rent(
			numberProvider: $numberProvider,
			service: $service,
			country: $country,
			operator: $operator,
			phoneException: $phoneException,
			timeout: $timeout,
		);
	}

	/**
	 * Twilio'nun kiralanabilir (satın alınmamış) numaralarını listeler
	 * (`GET /providers/twilio/availables`).
	 *
	 * @param string $country ISO ülke kodu (`US`, `GB`, `TR`...) (Zorunlu)
	 * @param bool|null $sms SMS kabiliyeti filtresi (varsayılan `true`)
	 * @param bool|null $mms MMS kabiliyeti filtresi (varsayılan `false`)
	 * @param bool|null $voice Voice kabiliyeti filtresi (varsayılan `false`)
	 * @param string|null $type numara tipi: `Local`, `Mobile`, `National`, `TollFree`
	 * @return array<string, mixed>
	 */
	public function availables(
		string $country,
		?bool $sms = null,
		?bool $mms = null,
		?bool $voice = null,
		?string $type = null,
		?int $timeout = null,
	): array {
		$params = array_filter([
			'country' => $country,
			'sms' => $sms === null ? null : ($sms ? 'true' : 'false'),
			'mms' => $mms === null ? null : ($mms ? 'true' : 'false'),
			'voice' => $voice === null ? null : ($voice ? 'true' : 'false'),
			'type' => $type,
		], static fn ($v) => $v !== null);

		$url = Transport::buildUrl($this->baseUrl, '/providers/twilio/availables', $params);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.availables', 'number_provider' => 'twilio' ],
			'meta' => [ 'number_provider' => 'twilio' ],
		]);
	}

	/**
	 * Provider'a göre ülke başına operatör listesini döner
	 * (`GET /providers/{number_provider}/operators`, bugün yalnızca herosms destekler).
	 *
	 * @param int|string|null $country o ülkeyle sınırla
	 * @return array<string, mixed>
	 */
	public function operators(string $numberProvider = 'herosms', int|string|null $country = null, ?int $timeout = null): array
	{
		$params = $country !== null ? [ 'country' => $country ] : [];
		$url = Transport::buildUrl($this->baseUrl, "/providers/{$numberProvider}/operators", $params);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.operators', 'number_provider' => $numberProvider ],
			'meta' => [ 'number_provider' => $numberProvider ],
		]);
	}

	/**
	 * Hero SMS'ten SMS'in tekrar gönderilmesini ister
	 * (`POST /providers/{number_provider}/resend`, bugün yalnızca herosms destekler).
	 *
	 * @param string $sid numaranın `numbers.id`'si (`/numbers/list` cevabındaki `sid`) (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function resend(string $sid, string $numberProvider = 'herosms', ?int $timeout = null): array
	{
		$url = Transport::buildUrl($this->baseUrl, "/providers/{$numberProvider}/resend");

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => [ 'sid' => $sid ],
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.resend', 'number_provider' => $numberProvider ],
			'meta' => [ 'number_provider' => $numberProvider ],
		]);
	}

	/**
	 * Bir numarayı bu projeye eklemek için tek kullanımlık bir token/QR üretir
	 * (`POST /providers/mobile/claim/rest`). 30 saniye içinde tüketilmezse
	 * geçersizleşir — canlı/otomatik yenilenen bir akış için `claimSocketUrl()`
	 * tercih edilmelidir.
	 *
	 * @param string|null $label panelin kendi notu
	 * @param bool|null $preview `true` ise JSON yerine QR'ı resim olarak döner
	 * @return array<string, mixed>
	 */
	public function claimToken(?string $label = null, ?bool $preview = null, ?int $timeout = null): array
	{
		$params = $preview === null ? [] : [ 'preview' => $preview ? 'true' : 'false' ];
		$body = array_filter([ 'label' => $label ], static fn ($v) => $v !== null);

		$url = Transport::buildUrl($this->baseUrl, '/providers/mobile/claim/rest', $params);

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => $body,
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.claim_token', 'number_provider' => 'mobile' ],
			'meta' => [ 'number_provider' => 'mobile' ],
		]);
	}

	/**
	 * Mobil cihaz eşleştirme WebSocket'inin URL'ini üretir. Önce sunucu tarafında
	 * `X-API-Key` ile tek kullanımlık, kısa ömürlü (60 sn) bir bilet alır
	 * (`POST /providers/mobile/claim/ticket`); dönen URL yalnızca bu bileti
	 * taşır, projenin API anahtarını taşımaz. Bu yüzden URL tarayıcıya
	 * verilebilir. URL ilk bağlantıda tüketilir ve süresi dolmadan açılmalıdır —
	 * bkz. clearance-rest-numbers API.md "GET /providers/mobile/claim/socket".
	 *
	 * @param string|null $label her `qr` event'inde üretilen token'a yazılan not
	 */
	public function claimSocketUrl(?string $label = null, ?int $timeout = null): string
	{
		$body = array_filter([ 'label' => $label ], static fn ($v) => $v !== null);

		$res = $this->transport->send(Transport::buildUrl($this->baseUrl, '/providers/mobile/claim/ticket'), [
			'method' => 'POST',
			'body' => $body,
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.mobile_claim_ticket', 'number_provider' => 'mobile' ],
			'meta' => [ 'number_provider' => 'mobile' ],
		]);

		$httpUrl = Transport::buildUrl($this->baseUrl, '/providers/mobile/claim/socket', [ 'mobile_claim_ticket' => $res['mobile_claim_ticket'] ]);

		return preg_replace('#^http#', 'ws', $httpUrl);
	}

	/**
	 * Mobil eşleştirme uygulamasının (SIM Bridge) en son APK'sını indirmek için
	 * doğrudan bağlantı üretir. HTTP isteği yapmaz, auth gerektirmez.
	 */
	public function downloadApkUrl(): string
	{
		return Transport::buildUrl($this->baseUrl, '/providers/mobile/download_apk');
	}

	/**
	 * Projenin numara envanterini süzer (`GET /items`): durum, provider, capability, telefon
	 * numarası ve metadata'ya göre; cursor sayfalı. Yanıt: `['items' => [...], 'next_cursor' => ?string]`.
	 *
	 * @param string|string[]|null $status `ACTIVE`, `OFFLINE`, `SIM_REMOVED`, `MOVED`, `RELEASED`, `EXPIRED`, `UNASSIGNED`
	 * @param string|string[]|null $numberProvider `twilio`, `mobile`, `herosms`
	 * @param string|string[]|null $capability `sms`, `mms`, `voice`, `fax`
	 * @param string|null $phoneNumber tam eşleşme (E.164)
	 * @param array<string, string>|null $metadata `['owner_id' => 'org_1']` → `metadata.owner_id=org_1`
	 * @param string|string[]|null $metadataAbsent bu metadata anahtarlarını taşımayanlar
	 * @param int|null $limit 1-200
	 * @param string|null $cursor önceki yanıtın `next_cursor`'ı
	 * @return array<string, mixed>
	 */
	public function search(
		array|string|null $status = null,
		array|string|null $numberProvider = null,
		array|string|null $capability = null,
		?string $phoneNumber = null,
		?array $metadata = null,
		array|string|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
		?int $timeout = null,
	): array {
		$params = [
			'status' => Query::csv($status),
			'number_provider' => Query::csv($numberProvider),
			'capability' => Query::csv($capability),
			'phone_number' => $phoneNumber,
			'limit' => $limit,
			'cursor' => $cursor,
			...Query::metadata($metadata, $metadataAbsent),
		];

		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/items', $params), [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.search' ],
		]);
	}

	/**
	 * `search`'ü sayfalar arasında öğe öğe dolaşır; cursor'ı kendisi yönetir.
	 *
	 * @param string|string[]|null $status
	 * @param string|string[]|null $numberProvider
	 * @param string|string[]|null $capability
	 * @param array<string, string>|null $metadata
	 * @param string|string[]|null $metadataAbsent
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterate(
		array|string|null $status = null,
		array|string|null $numberProvider = null,
		array|string|null $capability = null,
		?string $phoneNumber = null,
		?array $metadata = null,
		array|string|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
		?int $timeout = null,
	): \Generator {
		yield from Query::paginate(
			fn (?string $next) => $this->search($status, $numberProvider, $capability, $phoneNumber, $metadata, $metadataAbsent, $limit, $next, $timeout),
			'items',
			$cursor,
		);
	}

	/**
	 * Tek numara (`GET /items/:id`). `$id`, `search` öğesindeki `id`'dir (Twilio `providerSid`'i
	 * de kabul edilir). Yanıt: `['item' => [...]]`; `item['version']` metadata sürümüdür.
	 *
	 * @return array<string, mixed>
	 */
	public function get(string $id, ?int $timeout = null): array
	{
		if ($id === '') {
			throw new ChallengeRequestException('id is required.', service: 'numbers');
		}

		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/items/' . rawurlencode($id)), [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.get' ],
		]);
	}

	/**
	 * Numaranın projeye özel metadata'sını JSON Merge Patch ile günceller (`PATCH /items/:id`):
	 * verilen anahtarlar birleştirilir, değeri `null` olan silinir. `$ifMatch` verilirse yalnızca
	 * güncel `version` ile eşleşirse uygulanır; aksi halde `ChallengePreconditionException` (HTTP 412,
	 * `getCurrentVersion()`) fırlar — aynı numarayı iki harici varlığa yarışarak atamayı önler.
	 *
	 * @param array<string, mixed> $metadata merge patch (≤ 16 KB, ≤ 5 seviye)
	 * @param int|string|null $ifMatch beklenen metadata sürümü (`3` ya da `'"3"'`)
	 * @return array<string, mixed> `['item' => [...]]`
	 */
	public function updateMetadata(string $id, array $metadata, int|string|null $ifMatch = null, ?int $timeout = null): array
	{
		if ($id === '') {
			throw new ChallengeRequestException('id is required.', service: 'numbers');
		}

		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/items/' . rawurlencode($id)), [
			'method' => 'PATCH',
			'body' => [ 'metadata' => Query::object($metadata) ],
			'headers' => Query::ifMatch($ifMatch),
			'timeout' => $timeout,
			'service' => 'numbers',
			'labels' => [ 'op' => 'numbers.update_metadata' ],
		]);
	}
}
