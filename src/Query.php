<?php

namespace ClearanceRest;

/**
 * Servislerin ortak sorgu/başlık yardımcıları (envanter listeleme, metadata, koşullu güncelleme).
 */
final class Query
{
	/**
	 * Dizi ya da string alan → virgülle ayrılmış string; boşsa `null`.
	 *
	 * @param string|string[]|null $value
	 */
	public static function csv(array|string|null $value): ?string
	{
		if ($value === null) {
			return null;
		}

		$list = array_values(array_filter(array_map('strval', (array) $value), static fn (string $v) => $v !== ''));

		return $list === [] ? null : implode(',', $list);
	}

	/**
	 * `timestamp` parametresi: sayı ya da string aynen gider; `DateTimeInterface` epoch milisaniyeye çevrilir.
	 */
	public static function timestamp(int|string|\DateTimeInterface|null $value): int|string|null
	{
		if ($value instanceof \DateTimeInterface) {
			return (int) $value->format('Uv');
		}

		return $value;
	}

	/**
	 * `['owner_id' => 'org_1']` → `['metadata.owner_id' => 'org_1']`; `$absent` virgüllü liste.
	 *
	 * @param array<string, scalar>|null $metadata
	 * @param string|string[]|null $absent
	 * @return array<string, string>
	 */
	public static function metadata(?array $metadata, array|string|null $absent): array
	{
		$params = [];
		foreach ($metadata ?? [] as $key => $value) {
			$params["metadata.{$key}"] = (string) $value;
		}

		$absentList = self::csv($absent);
		if ($absentList !== null) {
			$params['metadata_absent'] = $absentList;
		}

		return $params;
	}

	/**
	 * Boş PHP dizisi JSON'a `[]` olarak gider; metadata gibi alanlar bir JSON nesnesi olmalı.
	 *
	 * @param array<string, mixed> $value
	 */
	public static function object(array $value): array|\stdClass
	{
		return $value === [] ? new \stdClass() : $value;
	}

	/**
	 * `$ifMatch`: sürüm numarası (`3`), tırnaklı etiket (`'"3"'`) ya da `'*'`.
	 *
	 * @return array<string, string>
	 */
	public static function ifMatch(int|string|null $ifMatch): array
	{
		if ($ifMatch === null) {
			return [];
		}

		$text = trim((string) $ifMatch);

		return [ 'If-Match' => ($text === '*' || str_starts_with($text, '"') || str_starts_with($text, 'W/')) ? $text : "\"{$text}\"" ];
	}

	/**
	 * `null` olmayan değerleri bırakır; sıfır, `false` ve boş string korunur.
	 *
	 * @param array<string, mixed> $values
	 * @return array<string, mixed>
	 */
	public static function present(array $values): array
	{
		return array_filter($values, static fn (mixed $v) => $v !== null);
	}

	/**
	 * Cursor sayfalı bir listelemeyi öğe öğe dolaşır. `$fetchPage(?string $cursor)` yanıt gövdesini
	 * döner; `$itemsKey` gövdedeki dizinin adıdır, `next_cursor` boşalınca biter.
	 *
	 * @param callable(?string): array<string, mixed> $fetchPage
	 * @return \Generator<int, array<string, mixed>>
	 */
	public static function paginate(callable $fetchPage, string $itemsKey, ?string $firstCursor = null): \Generator
	{
		$cursor = $firstCursor;
		do {
			$page = $fetchPage($cursor);
			foreach ($page[$itemsKey] ?? [] as $item) {
				yield $item;
			}
			$cursor = $page['next_cursor'] ?? null;
		} while ($cursor !== null && $cursor !== '');
	}
}
