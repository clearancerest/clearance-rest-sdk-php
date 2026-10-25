<?php

namespace ClearanceRest\Services;

use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Exceptions\Internal\WaitNoCodeException;
use ClearanceRest\Query;
use ClearanceRest\Transport;

final class Emails
{
	private const OAUTH_PROVIDERS = [ 'gmail', 'outlook' ];
	private const DISCONNECT_PROVIDERS = [ 'gmail', 'outlook', 'cloudflare' ];

	public function __construct(
		private readonly Transport $transport,
		private readonly string $baseUrl,
	) {
	}

	/**
	 * @param string[] $allowed
	 */
	private function requireProvider(string $emailProvider, array $allowed = self::OAUTH_PROVIDERS): string
	{
		if (!in_array($emailProvider, $allowed, true)) {
			$names = implode(' or ', array_map(static fn (string $name) => "'{$name}'", $allowed));
			throw new ChallengeRequestException("emailProvider must be {$names}, got: {$emailProvider}", service: 'emails');
		}

		return $emailProvider;
	}

	/**
	 * Eşleşen bir e-posta gelene kadar senkron olarak bekler.
	 *
	 * Süre dolarsa `ChallengeTimeoutException` fırlatır. Bir `codeRegex` verildiyse
	 * ve eşleşen e-postadan kod çıkarılamadıysa `ChallengeNoResultException` fırlatır
	 * (`requireCode: false` ile kapatılabilir — o zaman `code: null` içeren gövde döner).
	 *
	 * @param string|null $emailAccount alıcı e-posta adresi
	 * @param string|null $emailSender gönderici e-posta adresi
	 * @param int|null $timestamp bu andan sonra gelen e-postalar dikkate alınır
	 * @param string|null $matchRegex e-posta içeriği filtresi
	 * @param string|null $codeRegex e-posta içeriğinden kod çıkarma regex'i
	 * @param bool $requireCode `codeRegex` verildiyse kod zorunlu mu
	 * @return array<string, mixed>
	 */
	public function wait(
		?string $emailAccount = null,
		?string $emailSender = null,
		?int $timestamp = null,
		?string $matchRegex = null,
		?string $codeRegex = null,
		bool $requireCode = true,
		?int $timeout = null,
	): array {
		$params = array_filter([
			'email_account' => $emailAccount,
			'email_sender' => $emailSender,
			'timestamp' => $timestamp,
			'match_regex' => $matchRegex,
			'code_regex' => $codeRegex,
		], static fn ($v) => $v !== null);

		$url = Transport::buildUrl($this->baseUrl, '/get-email', $params);

		$needCode = $codeRegex !== null && $requireCode;

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.wait' ],
			'rules' => $needCode
				? [
					[ static fn ($d) => $d === null || ($d['code'] ?? null) === null || $d['code'] === '', WaitNoCodeException::class ],
					[ static fn () => true, 'ok' ],
				]
				: null,
		]);
	}

	/**
	 * `/{email_provider}/oauth/start`'ı sunucu-sunucu çağırır ve kullanıcının tarayıcısının
	 * yönlendirileceği consent URL'ini döner. `clientState` opaktır — callback'te
	 * (hem front-channel query'de hem de `oauthResult`'ın gövdesinde) aynen geri gelir;
	 * çağıran bunu hangi oturuma/kullanıcıya ait olduğunu doğrulamak için kullanabilir.
	 *
	 * @param string $emailProvider 'gmail' | 'outlook' (Zorunlu)
	 * @param string $returnUrl OAuth tamamlandığında dönülecek URL (Zorunlu)
	 * @param string $clientState opak durum değeri (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function oauthStart(string $emailProvider, string $returnUrl, string $clientState, ?int $timeout = null): array
	{
		$emailProvider = $this->requireProvider($emailProvider);

		$url = Transport::buildUrl($this->baseUrl, "/{$emailProvider}/oauth/start", [
			'return_url' => $returnUrl,
			'client_state' => $clientState,
		]);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.oauth_start', 'email_provider' => $emailProvider ],
			'meta' => [ 'email_provider' => $emailProvider ],
		]);
	}

	/**
	 * `/{email_provider}/oauth/callback`'ten sonra üretilen tek kullanımlık `token`'ı
	 * sunucu-sunucu teyit eder. Token ilk okunuşta silinir — bir callback isteği
	 * başına yalnızca bir kez çağrılmalıdır.
	 *
	 * @param string $emailProvider 'gmail' | 'outlook' (Zorunlu)
	 * @param string $token `oauth/callback`'in ürettiği tek kullanımlık token (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function oauthResult(string $emailProvider, string $token, ?int $timeout = null): array
	{
		$emailProvider = $this->requireProvider($emailProvider);

		$url = Transport::buildUrl($this->baseUrl, "/{$emailProvider}/oauth/result", [ 'token' => $token ]);

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.oauth_result', 'email_provider' => $emailProvider ],
			'meta' => [ 'email_provider' => $emailProvider ],
		]);
	}

	/**
	 * Bu tenant için bağlı tüm hesapları (`emailProvider`'a göre gmail veya outlook)
	 * listeler (`GET /{email_provider}/accounts`). Token'lar asla dönmez.
	 *
	 * @param string $emailProvider 'gmail' | 'outlook' (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function accounts(string $emailProvider, ?int $timeout = null): array
	{
		$emailProvider = $this->requireProvider($emailProvider);

		$url = Transport::buildUrl($this->baseUrl, "/{$emailProvider}/accounts");

		return $this->transport->send($url, [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.accounts', 'email_provider' => $emailProvider ],
			'meta' => [ 'email_provider' => $emailProvider ],
		]);
	}

	/**
	 * Bir hesabın watch/subscription'ını durdurur ve kaydını siler
	 * (`POST /{email_provider}/accounts/disconnect`). Hesap zaten bağlı değilse
	 * servis `404` döner — bu durumda `ChallengeRequestException` fırlar
	 * (`getStatus() === 404` ile ayırt edilebilir).
	 *
	 * @param string $emailProvider 'gmail' | 'outlook' (Zorunlu)
	 * @param string $email bağlantısı kesilecek hesabın adresi (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function disconnect(string $emailProvider, string $email, ?int $timeout = null): array
	{
		$emailProvider = $this->requireProvider($emailProvider, self::DISCONNECT_PROVIDERS);

		$url = Transport::buildUrl($this->baseUrl, "/{$emailProvider}/accounts/disconnect");

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => [ 'email' => $email ],
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.disconnect', 'email_provider' => $emailProvider ],
			'meta' => [ 'email_provider' => $emailProvider ],
		]);
	}

	/**
	 * Projeye atanmış `cloudflare` hesabının alan adları (`GET /cloudflare/domains`); adresler
	 * yalnızca bu alan adlarında eklenebilir. Hesap atanmamışsa liste boştur.
	 * Yanıt: `['success' => true, 'domains' => ['example.com', ...]]`.
	 *
	 * @return array<string, mixed>
	 */
	public function listCloudflareDomains(?int $timeout = null): array
	{
		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/cloudflare/domains'), [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.list_cloudflare_domains', 'email_provider' => 'cloudflare' ],
			'meta' => [ 'email_provider' => 'cloudflare' ],
		]);
	}

	/**
	 * Cloudflare Email Routing adresini projeye ekler (`POST /cloudflare/accounts`). Adresin alan
	 * adı, projeye atanmış `cloudflare` hesabında tanımlı olmalıdır; adres zaten kayıtlıysa servis
	 * `409` döner (`ChallengeRequestException`, `getStatus() === 409`).
	 * Yanıt: `['success' => true, 'account' => [...]]`.
	 *
	 * @param string $email eklenecek adres (Zorunlu)
	 * @return array<string, mixed>
	 */
	public function addCloudflareAddress(string $email, ?int $timeout = null): array
	{
		$url = Transport::buildUrl($this->baseUrl, '/cloudflare/accounts');

		return $this->transport->send($url, [
			'method' => 'POST',
			'body' => [ 'email' => $email ],
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.add_cloudflare_address', 'email_provider' => 'cloudflare' ],
			'meta' => [ 'email_provider' => 'cloudflare' ],
		]);
	}

	/**
	 * Projenin tüm e-posta hesaplarını süzer (`GET /accounts`): Gmail, Outlook ve Cloudflare
	 * adresleri tek listede, cursor sayfalı. Yanıt: `['accounts' => [...], 'next_cursor' => ?string]`;
	 * token alanları asla dönmez. `accounts()` provider başına liste verir, bu uç hepsini birleştirir.
	 *
	 * @param string|string[]|null $status `CONNECTED`, `RENEWING`, `REAUTH_REQUIRED`
	 * @param string|string[]|null $emailProvider `gmail`, `outlook`, `cloudflare`
	 * @param string|null $email tam eşleşme
	 * @param array<string, string>|null $metadata `['owner_id' => 'org_1']` → `metadata.owner_id=org_1`
	 * @param string|string[]|null $metadataAbsent bu metadata anahtarlarını taşımayanlar
	 * @param int|null $limit 1-200
	 * @param string|null $cursor önceki yanıtın `next_cursor`'ı
	 * @return array<string, mixed>
	 */
	public function searchAccounts(
		array|string|null $status = null,
		array|string|null $emailProvider = null,
		?string $email = null,
		?array $metadata = null,
		array|string|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
		?int $timeout = null,
	): array {
		$params = [
			'status' => Query::csv($status),
			'email_provider' => Query::csv($emailProvider),
			'email' => $email,
			'limit' => $limit,
			'cursor' => $cursor,
			...Query::metadata($metadata, $metadataAbsent),
		];

		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/accounts', $params), [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.search_accounts' ],
		]);
	}

	/**
	 * `searchAccounts`'u sayfalar arasında hesap hesap dolaşır; cursor'ı kendisi yönetir.
	 *
	 * @param string|string[]|null $status
	 * @param string|string[]|null $emailProvider
	 * @param array<string, string>|null $metadata
	 * @param string|string[]|null $metadataAbsent
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function iterateAccounts(
		array|string|null $status = null,
		array|string|null $emailProvider = null,
		?string $email = null,
		?array $metadata = null,
		array|string|null $metadataAbsent = null,
		?int $limit = null,
		?string $cursor = null,
		?int $timeout = null,
	): \Generator {
		yield from Query::paginate(
			fn (?string $next) => $this->searchAccounts($status, $emailProvider, $email, $metadata, $metadataAbsent, $limit, $next, $timeout),
			'accounts',
			$cursor,
		);
	}

	/**
	 * Tek hesap (`GET /accounts/:email`). Yanıt: `['account' => [...]]`; `account['version']`
	 * metadata sürümüdür.
	 *
	 * @return array<string, mixed>
	 */
	public function getAccount(string $email, ?int $timeout = null): array
	{
		if ($email === '') {
			throw new ChallengeRequestException('email is required.', service: 'emails');
		}

		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/accounts/' . rawurlencode($email)), [
			'method' => 'GET',
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.get_account' ],
		]);
	}

	/**
	 * Hesabın projeye özel metadata'sını JSON Merge Patch ile günceller (`PATCH /accounts/:email`):
	 * verilen anahtarlar birleştirilir, değeri `null` olan silinir. `$ifMatch` verilirse yalnızca güncel
	 * `version` ile eşleşirse uygulanır; aksi halde `ChallengePreconditionException` (HTTP 412,
	 * `getCurrentVersion()`) fırlar.
	 *
	 * @param array<string, mixed> $metadata merge patch (≤ 16 KB, ≤ 5 seviye)
	 * @param int|string|null $ifMatch beklenen metadata sürümü (`3` ya da `'"3"'`)
	 * @return array<string, mixed> `['account' => [...]]`
	 */
	public function updateAccountMetadata(string $email, array $metadata, int|string|null $ifMatch = null, ?int $timeout = null): array
	{
		if ($email === '') {
			throw new ChallengeRequestException('email is required.', service: 'emails');
		}

		return $this->transport->send(Transport::buildUrl($this->baseUrl, '/accounts/' . rawurlencode($email)), [
			'method' => 'PATCH',
			'body' => [ 'metadata' => Query::object($metadata) ],
			'headers' => Query::ifMatch($ifMatch),
			'timeout' => $timeout,
			'service' => 'emails',
			'labels' => [ 'op' => 'emails.update_account_metadata' ],
		]);
	}
}
