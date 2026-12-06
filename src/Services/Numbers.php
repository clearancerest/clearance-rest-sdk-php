<?php

namespace ClearanceRest\Services;

use ClearanceRest\Query;

/**
 * Numaralar (`/numbers`): katalog, kiralama, envanter ve SMS bekleme.
 */
final class Numbers extends Service
{
	protected const SERVICE = 'numbers';

	/**
	 * Numara tipi için ülkeler (`GET /numbers/catalog/countries`).
	 *
	 * @param string $type `temporary` | `monthly`
	 * @return array<string, mixed> `countries[]: { code, name }`
	 */
	public function catalogCountries(string $type): array
	{
		return $this->call('catalog_countries', 'GET', '/numbers/catalog/countries', [ 'type' => $type ]);
	}

	/**
	 * `temporary` numaralar için hedef servisler (`GET /numbers/catalog/services`).
	 *
	 * @param string|null $country ISO 3166-1 alpha-2; verilirse yalnızca o ülkede sunulanlar
	 * @param string|null $q adında ya da kodunda geçen servisler (büyük-küçük harf duyarsız)
	 * @return array<string, mixed> `services[]: { code, name }`
	 */
	public function catalogServices(?string $country = null, ?string $q = null): array
	{
		return $this->call('catalog_services', 'GET', '/numbers/catalog/services', Query::present([ 'country' => $country, 'q' => $q ]));
	}

	/**
	 * Bir ülkenin operatörleri, `temporary` numaralar için (`GET /numbers/catalog/operators`).
	 *
	 * @return array<string, mixed> `operators[]`
	 */
	public function catalogOperators(string $country): array
	{
		return $this->call('catalog_operators', 'GET', '/numbers/catalog/operators', [ 'country' => $country ]);
	}

	/**
	 * Numara fiyatı: sizin fiyatınız, maliyet değil (`GET /numbers/catalog/prices`).
	 *
	 * @param string $type `temporary` | `monthly`
	 * @param string|null $service hedef servis kodu (`temporary` için zorunlu)
	 * @param string|null $lineType `local` | `mobile` | `national` | `toll_free` (`monthly`; varsayılan `local`)
	 * @return array<string, mixed> `price: { type, country, service, line_type, price, available, period }`
	 */
	public function catalogPrices(string $type, string $country, ?string $service = null, ?string $lineType = null): array
	{
		return $this->call('catalog_prices', 'GET', '/numbers/catalog/prices', Query::present([
			'type' => $type,
			'country' => $country,
			'service' => $service,
			'line_type' => $lineType,
		]));
	}

	/**
	 * `monthly` için kiralanabilir numaralar (`GET /numbers/catalog/available`).
	 *
	 * @param string|null $lineType `local` | `mobile` | `national` | `toll_free`
	 * @param string|null $areaCode alan kodu (destekleniyorsa)
	 * @param string|null $contains numarada geçmesi gereken rakamlar
	 * @return array<string, mixed> `numbers[]: { phone_number, friendly_name, region, country, capabilities, price }`
	 */
	public function catalogAvailable(
		string $country,
		?string $lineType = null,
		?string $areaCode = null,
		?string $contains = null,
		?bool $mms = null,
		?bool $voice = null,
	): array {
		return $this->call('catalog_available', 'GET', '/numbers/catalog/available', Query::present([
			'country' => $country,
			'line_type' => $lineType,
			'area_code' => $areaCode,
			'contains' => $contains,
			'mms' => $mms,
			'voice' => $voice,
		]));
	}

	/**
	 * Numara kiralar (`POST /numbers/rent`). `temporary`: tek doğrulama SMS'i için kısa ömürlü
	 * numara (`service` zorunlu); `monthly`: ay ay yenilenen numara (`phoneNumber` ya da arama
	 * filtreleri). Ücretli: yanıtta `price` ve `balance` bulunur.
	 *
	 * @param string $type `temporary` | `monthly`
	 * @param string $country ISO 3166-1 alpha-2
	 * @param string|null $service hedef servis kodu (`temporary`)
	 * @param string|null $operator operatör (`temporary`)
	 * @param string|null $phoneNumber kiralanacak numara (E.164, `monthly`)
	 * @param string|null $lineType `local` | `mobile` | `national` | `toll_free` (`monthly`)
	 * @param float|null $maxPrice kabul edilen en yüksek fiyat (USD). Katalog fiyatından düşükse `max_price_too_low`; `temporary` kiralamada katalog fiyatı önce denenir, yüksek fiyatlar yalnızca bu değere kadar; verilmezse tavan katalog fiyatının yaklaşık 2 katıdır
	 * @param array<string, mixed>|null $metadata kiralanan numaraya yazılan metadata
	 * @return array<string, mixed> `item`, `price`, `balance`
	 */
	public function rent(
		string $type,
		string $country,
		?string $service = null,
		?string $operator = null,
		?string $phoneNumber = null,
		?string $lineType = null,
		?float $maxPrice = null,
		?array $metadata = null,
	): array {
		$body = Query::present([
			'type' => $type,
			'country' => $country,
			'service' => $service,
			'operator' => $operator,
			'phone_number' => $phoneNumber,
			'line_type' => $lineType,
			'max_price' => $maxPrice,
			'metadata' => $metadata === null ? null : Query::object($metadata),
		]);

		return $this->call('rent', 'POST', '/numbers/rent', body: $body);
	}

	/**
	 * Projenin numaraları, `assigned_at`'e göre yeni önce (`GET /numbers/items`). Sayfa `limit`'ten az
	 * öğe içerebilir; liste `next_cursor` `null` olunca biter.
	 *
	 * @param string|string[]|null $status `ACTIVE`, `OFFLINE`, `SIM_REMOVED`, `MOVED`, `RELEASED`, `EXPIRED`, `UNASSIGNED`
	 * @param string|string[]|null $type `temporary`, `monthly`, `device`
	 * @param string|string[]|null $capability `sms`, `mms`, `voice`, `fax`; hepsi açık olmalı
	 * @param string|null $phoneNumber tam eşleşme (E.164)
	 * @param array<string, scalar>|null $metadata `['owner_id' => 'org_1']` -> `metadata.owner_id=org_1`
	 * @param string|string[]|null $metadataAbsent bu metadata anahtarları olmayan numaralar
	 * @return array<string, mixed> `items[]`, `next_cursor`
	 */
	public function listItems(
		string|array|null $status = null,
		string|array|null $type = null,
		string|array|null $capability = null,
		?string $phoneNumber = null,
		?array $metadata = null,
		string|array|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
	): array {
		return $this->call('list_items', 'GET', '/numbers/items', Query::present([
			'status' => Query::csv($status),
			'type' => Query::csv($type),
			'capability' => Query::csv($capability),
			'phone_number' => $phoneNumber,
			'limit' => $limit,
			'cursor' => $cursor,
			...Query::metadata($metadata, $metadataAbsent),
		]));
	}

	/**
	 * `listItems`'i sayfalar arasında numara numara dolaşır.
	 *
	 * @param string|string[]|null $status
	 * @param string|string[]|null $type
	 * @param string|string[]|null $capability
	 * @param array<string, scalar>|null $metadata
	 * @param string|string[]|null $metadataAbsent
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterateItems(
		string|array|null $status = null,
		string|array|null $type = null,
		string|array|null $capability = null,
		?string $phoneNumber = null,
		?array $metadata = null,
		string|array|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
	): \Generator {
		yield from Query::paginate(
			fn (?string $next) => $this->listItems($status, $type, $capability, $phoneNumber, $metadata, $metadataAbsent, $limit, $next),
			'items',
			$cursor,
		);
	}

	/**
	 * Tek numara (`GET /numbers/items/{id}`).
	 *
	 * @return array<string, mixed> `item`
	 */
	public function getItem(string $id): array
	{
		return $this->call('get_item', 'GET', '/numbers/items/' . $this->segment($id));
	}

	/**
	 * Numaranın metadata'sını günceller (`PATCH /numbers/items/{id}`, JSON Merge Patch): verilen
	 * anahtarlar birleştirilir, değeri `null` olan silinir. `$ifMatch` verilirse yalnızca sürüm
	 * eşleşiyorsa uygulanır, aksi halde `PreconditionFailedException` (412) fırlar.
	 *
	 * @param array<string, mixed> $metadata
	 * @param int|string|null $ifMatch beklenen `metadata_version` (`3`, `'"3"'` ya da `'*'`)
	 * @return array<string, mixed> `item`
	 */
	public function updateItemMetadata(string $id, array $metadata, int|string|null $ifMatch = null): array
	{
		return $this->call(
			'update_item_metadata',
			'PATCH',
			'/numbers/items/' . $this->segment($id),
			body: [ 'metadata' => Query::object($metadata) ],
			headers: Query::ifMatch($ifMatch),
		);
	}

	/**
	 * Numarayı bırakır (`POST /numbers/items/{id}/release`). `temporary`: SMS gelmeden bırakılırsa
	 * ücret iade edilir; `monthly`: iade edilir ve yenilenmez; `device`: projeyle bağlantısı kesilir.
	 *
	 * @return array<string, mixed> `item`, `refunded`
	 */
	public function releaseItem(string $id): array
	{
		return $this->call('release_item', 'POST', '/numbers/items/' . $this->segment($id) . '/release');
	}

	/**
	 * `temporary` numara için SMS'i yeniden ister (`POST /numbers/items/{id}/resend`); ücretsiz.
	 *
	 * @return array<string, mixed>
	 */
	public function resendItem(string $id): array
	{
		return $this->call('resend_item', 'POST', '/numbers/items/' . $this->segment($id) . '/resend');
	}

	/**
	 * Numaraya SMS gelene kadar bekler (`GET /numbers/sms/wait`). `timestamp`'ten sonra gelmiş
	 * eşleşen bir SMS varsa hemen döner. Süre dolarsa `WaitTimeoutException` fırlar.
	 *
	 * @param string $number alıcı numara (E.164)
	 * @param string|null $sender yalnızca bu göndericiden gelenler
	 * @param int|string|\DateTimeInterface|null $timestamp bu andan sonra gelenler (saniye, milisaniye ya da mikrosaniye; `DateTimeInterface` verilebilir)
	 * @param string|null $matchRegex yalnızca gövdesi eşleşenler
	 * @param string|null $codeRegex gövdeden kod çıkarır (ilk yakalama grubu, yoksa tüm eşleşme) -> `code`
	 * @param int|null $timeout bekleme süresi (ms); yoksa istemcinin `timeout` değeri
	 * @param bool|null $markAsRead istek beklerken gelen SMS'i telefonda okundu işaretler (yalnızca cihaz numaraları; uygulamanın bildirim erişimi gerekir); yanıttaki `mark_as_read` sonucu bildirir
	 * @return array<string, mixed> `code`, `from`, `to`, `body`, `message_id`, `received_at`, `mark_as_read` (yalnızca `markAsRead: true` ile)
	 */
	public function waitForSms(
		string $number,
		?string $sender = null,
		int|string|\DateTimeInterface|null $timestamp = null,
		?string $matchRegex = null,
		?string $codeRegex = null,
		?int $timeout = null,
		?bool $markAsRead = null,
	): array {
		return $this->call('wait_for_sms', 'GET', '/numbers/sms/wait', Query::present([
			'number' => $number,
			'sender' => $sender,
			'timestamp' => Query::timestamp($timestamp),
			'match_regex' => $matchRegex,
			'code_regex' => $codeRegex,
			'mark_as_read' => $markAsRead,
		]), waits: true, timeout: $timeout);
	}

	/**
	 * Cihaz numarası bağlamak için tek kullanımlık (30 sn) QR token'ı üretir (`POST /numbers/device/claim/rest`).
	 * `qr_payload` Android uygulamasında taranır; `apk_url` uygulamanın indirme adresidir.
	 *
	 * @param string|null $label bağlanan numaraya projede gösterilecek etiket
	 * @return array<string, mixed> `token`, `expires_at`, `qr_payload`, `apk_url`
	 */
	public function deviceClaim(?string $label = null): array
	{
		return $this->call('device_claim', 'POST', '/numbers/device/claim/rest', body: Query::present([ 'label' => $label ]) ?: new \stdClass());
	}

	/**
	 * Canlı bağlama oturumu için tek kullanımlık (60 sn) bilet üretir (`POST /numbers/device/claim/ticket`). Tarayıcı
	 * `/numbers/device/claim/socket?mobile_claim_ticket=` adresine WebSocket açar; API anahtarı tarayıcıya verilmez.
	 *
	 * @param string|null $label bağlanan numaraya projede gösterilecek etiket
	 * @return array<string, mixed> `mobile_claim_ticket`, `expires_at`, `ttl_ms`, `apk_url`
	 */
	public function deviceClaimTicket(?string $label = null): array
	{
		return $this->call('device_claim_ticket', 'POST', '/numbers/device/claim/ticket', body: Query::present([ 'label' => $label ]) ?: new \stdClass());
	}
}
