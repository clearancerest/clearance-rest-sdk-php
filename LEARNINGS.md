# LEARNINGS

## 2026-10-06 — Guzzle middleware'i enjekte edilen client'a eklenemez
`new Client(httpClient: ...)` ile verilen Guzzle client'ının handler yığınına dışarıdan middleware itilemez; PHP tarafında inspector event'leri bu yüzden `Transport::send()` içinde üretilir.

## 2026-10-06 — Composer yalnızca kök paketin `repositories` alanını okur
`inspector-rest/sdk` VCS repository'siyle alındığı için bu SDK'yı kullanan her projenin `composer.json`'ına aynı `repositories` satırı eklenmelidir; aksi halde bağımlılık çözülemez.
