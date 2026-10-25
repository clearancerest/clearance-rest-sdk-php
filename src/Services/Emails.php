<?php

namespace ClearanceRest\Services;

use ClearanceRest\Query;

/**
 * E-postalar (`/emails`): bekleme, ekler, posta kutusu envanteri, OAuth bağlantısı, Cloudflare
 * adresleri ve yetkilendirme linkleri.
 */
final class Emails extends Service
{
	protected const SERVICE = 'emails';

	/**
	 * Filtrelere uyan en yeni e-postayı bekler (`GET /emails/wait`). Eşleşen bir e-posta zaten
	 * geldiyse hemen döner. Teslim edilen her e-posta bir kez ücretlendirilir (`price`, `balance`).
	 * Süre dolarsa `WaitTimeoutException` fırlar.
	 *
	 * @param string|null $emailAccount yalnızca bu adrese gelenler
	 * @param string|null $emailSender yalnızca bu adresten gelenler
	 * @param int|string|\DateTimeInterface|null $timestamp bu andan itibaren gelenler (saniye, milisaniye ya da mikrosaniye; `DateTimeInterface` verilebilir)
	 * @param string|null $matchRegex yalnızca metni, HTML'i ya da konusu eşleşenler
	 * @param string|null $codeRegex değer çıkarır (ilk yakalama grubu, yoksa tüm eşleşme) -> `code`
	 * @param bool|null $markAsRead yanıttan sonra e-postayı okundu işaretler (proje ayarı ve posta kutusu izni gerekir); yanıttaki `mark_as_read` sonucu bildirir
	 * @param int|null $timeout bekleme süresi (ms); yoksa istemcinin `timeout` değeri
	 * @return array<string, mixed> `id`, `code`, `from`, `to`, `subject`, `text`, `html`, `headers`, `attachments`, `price`, `balance`, ...
	 */
	public function wait(
		?string $emailAccount = null,
		?string $emailSender = null,
		int|string|\DateTimeInterface|null $timestamp = null,
		?string $matchRegex = null,
		?string $codeRegex = null,
		?bool $markAsRead = null,
		?int $timeout = null,
	): array {
		return $this->call('wait', 'GET', '/emails/wait', Query::present([
			'email_account' => $emailAccount,
			'email_sender' => $emailSender,
			'timestamp' => Query::timestamp($timestamp),
			'match_regex' => $matchRegex,
			'code_regex' => $codeRegex,
			'mark_as_read' => $markAsRead,
		]), waits: true, timeout: $timeout);
	}

	/**
	 * Projenin bir e-postasının ek dosyasını indirir (`GET /emails/attachments/{key}`); `key`
	 * `wait` yanıtındaki `attachments[].key` değeridir.
	 *
	 * @return array{content: string, content_type: string|null, headers: array<string, string>}
	 */
	public function getAttachment(string $key): array
	{
		return $this->call('get_attachment', 'GET', '/emails/attachments/' . $this->segment($key, 'key'), raw: true);
	}

	/**
	 * Projenin Gmail, Outlook ve Cloudflare adresleri, yeni önce (`GET /emails/accounts`). Durum
	 * filtresi yükleme sonrası uygulandığından sayfa `limit`'ten az öğe içerebilir; liste
	 * `next_cursor` `null` olunca biter.
	 *
	 * @param string|string[]|null $status `CONNECTED`, `RENEWING`, `REAUTH_REQUIRED`
	 * @param string|string[]|null $emailProvider `gmail`, `outlook`, `cloudflare`
	 * @param string|null $email tam eşleşme (büyük/küçük harf duyarsız)
	 * @param array<string, scalar>|null $metadata `['owner_id' => 'org_1']` -> `metadata.owner_id=org_1`
	 * @param string|string[]|null $metadataAbsent bu metadata anahtarları olmayan hesaplar
	 * @return array<string, mixed> `accounts[]`, `next_cursor`
	 */
	public function listAccounts(
		string|array|null $status = null,
		string|array|null $emailProvider = null,
		?string $email = null,
		?array $metadata = null,
		string|array|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
	): array {
		return $this->call('list_accounts', 'GET', '/emails/accounts', Query::present([
			'status' => Query::csv($status),
			'email_provider' => Query::csv($emailProvider),
			'email' => $email,
			'limit' => $limit,
			'cursor' => $cursor,
			...Query::metadata($metadata, $metadataAbsent),
		]));
	}

	/**
	 * `listAccounts`'u sayfalar arasında hesap hesap dolaşır.
	 *
	 * @param string|string[]|null $status
	 * @param string|string[]|null $emailProvider
	 * @param array<string, scalar>|null $metadata
	 * @param string|string[]|null $metadataAbsent
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterateAccounts(
		string|array|null $status = null,
		string|array|null $emailProvider = null,
		?string $email = null,
		?array $metadata = null,
		string|array|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
	): \Generator {
		yield from Query::paginate(
			fn (?string $next) => $this->listAccounts($status, $emailProvider, $email, $metadata, $metadataAbsent, $limit, $next),
			'accounts',
			$cursor,
		);
	}

	/**
	 * Tek posta kutusu (`GET /emails/accounts/{email}`).
	 *
	 * @return array<string, mixed> `account`
	 */
	public function getAccount(string $email): array
	{
		return $this->call('get_account', 'GET', '/emails/accounts/' . $this->segment($email, 'email'));
	}

	/**
	 * Posta kutusunun metadata'sını günceller (`PATCH /emails/accounts/{email}`, JSON Merge Patch):
	 * verilen anahtarlar birleştirilir, değeri `null` olan silinir. `$ifMatch` verilirse yalnızca sürüm
	 * eşleşiyorsa uygulanır, aksi halde `PreconditionFailedException` (412) fırlar.
	 *
	 * @param array<string, mixed> $metadata
	 * @param int|string|null $ifMatch beklenen `metadata_version` (`3`, `'"3"'` ya da `'*'`)
	 * @return array<string, mixed> `account`
	 */
	public function updateAccountMetadata(string $email, array $metadata, int|string|null $ifMatch = null): array
	{
		return $this->call(
			'update_account_metadata',
			'PATCH',
			'/emails/accounts/' . $this->segment($email, 'email'),
			body: [ 'metadata' => Query::object($metadata) ],
			headers: Query::ifMatch($ifMatch),
		);
	}

	/**
	 * Posta kutusunu projeden çıkarır ve bildirimleri durdurur (`POST /emails/accounts/{email}/disconnect`).
	 *
	 * @return array<string, mixed>
	 */
	public function disconnectAccount(string $email): array
	{
		return $this->call('disconnect_account', 'POST', '/emails/accounts/' . $this->segment($email, 'email') . '/disconnect');
	}

	/**
	 * Gmail ya da Outlook bağlantısını başlatır (`GET /emails/{email_provider}/oauth/start`).
	 * Backend'inizden çağırın ve kullanıcının tarayıcısını dönen `authorize_url`'e yönlendirin;
	 * onay ekranından sonra tarayıcı `result_token` ve `client_state` ile `returnUrl`'e döner.
	 *
	 * @param string $emailProvider `gmail` | `outlook`
	 * @param string $returnUrl onay sonrası dönülecek URL; origin'i projenin izinli dönüş origin'lerinde olmalı
	 * @param string|null $clientState `returnUrl`'e ve sonuca aynen eklenen opak değer
	 * @return array<string, mixed> `authorize_url`
	 */
	public function oauthStart(string $emailProvider, string $returnUrl, ?string $clientState = null): array
	{
		return $this->call(
			'oauth_start',
			'GET',
			'/emails/' . $this->segment($emailProvider, 'emailProvider') . '/oauth/start',
			Query::present([ 'return_url' => $returnUrl, 'client_state' => $clientState ]),
		);
	}

	/**
	 * Bağlantı sonucunu okur (`GET /emails/{email_provider}/oauth/result`). Token tek kullanımlıktır
	 * ve tarayıcı döndükten 10 dakika sonra geçersiz olur. Başarısız bağlantı da başarılı bir
	 * okumadır: `status: "failed"` ve `error` kodu döner.
	 *
	 * @param string $emailProvider `gmail` | `outlook`
	 * @param string $token `return_url`'e eklenen `result_token`
	 * @return array<string, mixed> `status`, `email`, `email_provider`, `error`, `client_state`
	 */
	public function oauthResult(string $emailProvider, string $token): array
	{
		return $this->call(
			'oauth_result',
			'GET',
			'/emails/' . $this->segment($emailProvider, 'emailProvider') . '/oauth/result',
			[ 'token' => $token ],
		);
	}

	/**
	 * Cloudflare adresleri için kullanılabilir alan adları (`GET /emails/cloudflare/domains`).
	 *
	 * @return array<string, mixed> `domains[]`
	 */
	public function cloudflareDomains(): array
	{
		return $this->call('cloudflare_domains', 'GET', '/emails/cloudflare/domains');
	}

	/**
	 * Proje için bir Cloudflare adresi ekler (`POST /emails/cloudflare/accounts`); yetkilendirme gerekmez.
	 * Adres `cloudflareDomains()` alan adlarından birinde olmalıdır.
	 *
	 * @return array<string, mixed> `account`
	 */
	public function createCloudflareAccount(string $email): array
	{
		return $this->call('create_cloudflare_account', 'POST', '/emails/cloudflare/accounts', body: [ 'email' => $email ]);
	}

	/**
	 * Yetkilendirme linki oluşturur (`POST /emails/auth-links`): herkesin hesap açmadan projeye Gmail
	 * ya da Outlook posta kutusu bağlamasını sağlayan, süreli herkese açık link. Ücretsizdir.
	 *
	 * @param int|null $expiresIn geçerlilik süresi (saniye; 3600-2592000, varsayılan 604800)
	 * @param int|null $maxUses en çok kaç bağlantı (varsayılan 1, 0 = sınırsız)
	 * @param string[]|null $providers `gmail`, `outlook`
	 * @param string|null $locale `en` | `tr`
	 * @param string|null $returnUrl bağlantı sonrası dönülecek URL (projenin izinli dönüş origin'lerinde)
	 * @param array<string, mixed>|null $metadata bağlanan her posta kutusunun metadata'sına yazılır ve `email_account.connected` olayında gelir
	 * @param array{name?: string, logo_url?: string, description?: string, primary_color?: string}|null $branding projenin varsayılan görünümünü alan alan ezer
	 * @return array<string, mixed> `id`, `url`, `status`, `expires_at`, `max_uses`, `use_count`, ...
	 */
	public function createAuthLink(
		?int $expiresIn = null,
		?int $maxUses = null,
		?array $providers = null,
		?string $locale = null,
		?string $returnUrl = null,
		?array $metadata = null,
		?array $branding = null,
	): array {
		return $this->call('create_auth_link', 'POST', '/emails/auth-links', body: Query::present([
			'expires_in' => $expiresIn,
			'max_uses' => $maxUses,
			'providers' => $providers,
			'locale' => $locale,
			'return_url' => $returnUrl,
			'metadata' => $metadata === null ? null : Query::object($metadata),
			'branding' => $branding === null ? null : Query::object($branding),
		]) ?: new \stdClass());
	}

	/**
	 * Yetkilendirme linkleri (`GET /emails/auth-links`).
	 *
	 * @param string|string[]|null $status `active`, `expired`, `revoked`, `exhausted`
	 * @return array<string, mixed> `links[]`, `next_cursor`
	 */
	public function listAuthLinks(string|array|null $status = null, ?int $limit = null, ?string $cursor = null): array
	{
		return $this->call('list_auth_links', 'GET', '/emails/auth-links', Query::present([
			'status' => Query::csv($status),
			'limit' => $limit,
			'cursor' => $cursor,
		]));
	}

	/**
	 * `listAuthLinks`'i sayfalar arasında link link dolaşır.
	 *
	 * @param string|string[]|null $status
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterateAuthLinks(string|array|null $status = null, ?int $limit = null, ?string $cursor = null): \Generator
	{
		yield from Query::paginate(fn (?string $next) => $this->listAuthLinks($status, $limit, $next), 'links', $cursor);
	}

	/**
	 * Tek link ve onunla bağlanan posta kutuları (`GET /emails/auth-links/{id}`, `uses[]`).
	 *
	 * @return array<string, mixed>
	 */
	public function getAuthLink(string $id): array
	{
		return $this->call('get_auth_link', 'GET', '/emails/auth-links/' . $this->segment($id));
	}

	/**
	 * Linki iptal eder (`DELETE /emails/auth-links/{id}`); link hemen çalışmaz olur, onunla
	 * bağlanmış posta kutuları bağlı kalır.
	 *
	 * @return array<string, mixed>
	 */
	public function revokeAuthLink(string $id): array
	{
		return $this->call('revoke_auth_link', 'DELETE', '/emails/auth-links/' . $this->segment($id));
	}
}
