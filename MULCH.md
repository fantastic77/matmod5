# Модель «ґрунт – мульча» (чисельні експерименти статті)

Зв’язане тепло- та вологоперенесення в ґрунті під тонким шаром мульчі. Мульча врахована балансовими
граничними умовами третього роду (3.23), (3.24); МСЕ з квадратичними елементами, схема Кранка–Ніколсона,
модифікований метод Пікара, адаптивний крок за часом. Базу даних не використовує: результати зберігаються
як JSON у `storage/app/mulch/runs`.

## Файли

- `app/Services/Mulch/` — розв’язувач:
  `Physics`, `Soil` (ван Генухтен – Муалем, пара, λ_s Chung–Horton), `Mulch` (λ_m(θ_m,T), r_m),
  `Atmosphere`, `FiniteElements`, `BandMatrix` (стрічковий розв’язувач), `Model` (рівняння, граничні умови,
  крок КН + Пікар, адаптивний Δt), `Scenario` (польовий сценарій і 10 випадків табл. 3), `Analyzer` (показники),
  `Report` + `XlsxWriter` (графіки, Excel), `RunStore` (збереження).
- `app/Http/Controllers/MulchController.php`, `routes/web.php`, `resources/views/mulch/*` — вебінтерфейс.
- `app/Console/Commands/MulchExperiments.php` — команда `mulch:experiments`.

## Запуск

```
php artisan mulch:experiments            # усі 10 випадків статті (найдовше — відкритий ґрунт)
php artisan mulch:experiments L0 L5      # окремі випадки
php artisan serve                        # або сайт OSPanel → /mulch
```

Сторінки: `/mulch` — форма й список розрахунків, `/mulch/runs/{id}` — результати і Excel,
`/mulch/article` — табл. 3 і рис. 2–5 за результатами `mulch:experiments`.

Потрібні розширення PHP: `zip` (для Excel), `mbstring`.
