# LEARNINGS

## 2026-10-06 — Guzzle middleware'i enjekte edilen client'a eklenemez
`new Client(['http_client' => ...])` ile verilen Guzzle client'ının handler yığınına dışarıdan middleware itilemez; inspector olayları bu yüzden `Transport::request()` içinde üretilir.

## 2026-10-25 — Bekleme uçlarında zaman aşımı hata durumuyla gelmez
`numbers/sms/wait` ve `emails/wait` süre dolunca HTTP 200 + `{ success: false, error: { code: "wait_timeout" } }` döner. Yalnızca HTTP durumuna bakan bir istemci bunu başarı sanır; SDK `success: false` zarfını her durumda hata sayar.

## 2026-10-25 — Composer yalnızca kök paketin `repositories` alanını okur
Bir bağımlılık VCS repository'siyle alınırsa o paketi kullanan her projenin `composer.json`'ına aynı satır eklenmek zorunda kalır. Bu yüzden inspector paketi zorunlu bağımlılık değil, `suggest` ve yapısal (duck-typed) bir `inspector` seçeneğidir.
