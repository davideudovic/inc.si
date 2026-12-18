-- 2026-12-18 (user decision): Content → Data. Every figure the site processes and shows lives here, not in page HTML;
-- pages use {{data:KEY …}} placeholders (App\Cms\Datasets), so an update (by hand now, by bin/cron.php later) shows everywhere.
-- Seeded from /semafor as published on 30. 11. 2026: 23 indicators, 4 market temperatures and their weekly history.
CREATE TABLE IF NOT EXISTS datasets (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    dkey        VARCHAR(60)  NOT NULL,                 -- placeholder key: {{data:cape}}
    collection  VARCHAR(40)  NOT NULL,                 -- semafor
    section     VARCHAR(80)  NOT NULL DEFAULT '',      -- Ameriške delnice
    position    INT          NOT NULL DEFAULT 0,
    kind        ENUM('indicator','temperature') NOT NULL DEFAULT 'indicator',
    name        VARCHAR(190) NOT NULL,
    unit        VARCHAR(40)  NOT NULL DEFAULT '',
    decimals    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    signed      TINYINT(1)   NOT NULL DEFAULT 0,       -- show "+" on positive values
    value       DECIMAL(24,8) NULL,
    prev_value  DECIMAL(24,8) NULL,                    -- "prejšnji teden"
    zone        ENUM('green','amber','red') NULL,      -- temperatures: from the value (green < 45, amber 45-74, red 75+)
    note        VARCHAR(500) NOT NULL DEFAULT '',      -- context line under the value
    data_date   DATE         NULL,                     -- date the data refers to (freshness)
    date_label  VARCHAR(255) NOT NULL DEFAULT '',      -- shown in the sources ("Obdobje podatkov: 2. četrtletje 2026"); empty = "Datum podatka: <data_date>"
    sources     TEXT         NOT NULL,                 -- HTML links to the sources
    frequency   ENUM('daily','weekly','monthly','quarterly') NOT NULL DEFAULT 'daily',
    update_mode ENUM('manual','auto') NOT NULL DEFAULT 'manual',
    last_error  VARCHAR(500) NOT NULL DEFAULT '',      -- automatic update: last failure
    updated_at  DATETIME     NOT NULL,                 -- UTC; max per collection = review date on the page
    updated_by  INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dkey (dkey),
    KEY idx_collection (collection, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dataset_points (
    dataset_id INT UNSIGNED NOT NULL,
    d          DATE          NOT NULL,
    value      DECIMAL(24,8) NOT NULL,
    PRIMARY KEY (dataset_id, d),
    CONSTRAINT fk_points_dataset FOREIGN KEY (dataset_id) REFERENCES datasets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO datasets (dkey, collection, section, position, kind, name, unit, decimals, signed, value, prev_value, zone, note, data_date, date_label, sources, frequency, updated_at) VALUES
('temp-us', 'semafor', 'Ameriške delnice', 5, 'temperature', 'Temperatura trga: Ameriške delnice', '', 0, 0, 63.0, 61.0, NULL, 'Izrazit optimizem', '2026-11-30', '', '', 'weekly', '2026-11-30 12:00:00'),
('temp-crypto', 'semafor', 'Kriptotrg', 5, 'temperature', 'Temperatura trga: Kriptotrg', '', 0, 0, 17.0, 18.0, NULL, 'Skrajni strah', '2026-11-30', '', '', 'weekly', '2026-11-30 12:00:00'),
('temp-gold', 'semafor', 'Zlato', 5, 'temperature', 'Temperatura trga: Zlato', '', 0, 0, 67.0, 67.0, NULL, 'Izrazit optimizem', '2026-11-30', '', '', 'weekly', '2026-11-30 12:00:00'),
('temp-si', 'semafor', 'Slovenske delnice', 5, 'temperature', 'Temperatura trga: Slovenske delnice', '', 0, 0, 57.0, 57.0, NULL, 'Izrazit optimizem', '2026-11-30', '', '', 'weekly', '2026-11-30 12:00:00'),
('cape', 'semafor', 'Ameriške delnice', 10, 'indicator', 'Shillerjev CAPE', '×', 1, 0, 36.4, 36.4, 'red', 'Dolgoročno povprečje od leta 1871: 17,5 ×', '2026-11-20', '', '<a href="https://www.longtermtrends.com/sp500-price-earnings-shiller-pe-ratio/" target="_blank" rel="noopener">longtermtrends.com, po podatkih Roberta Shillerja</a>', 'daily', '2026-11-30 12:00:00'),
('buffett', 'semafor', 'Ameriške delnice', 20, 'indicator', 'Buffettov kazalnik', '% BDP', 0, 0, 255.0, 255.0, 'red', '+73 % glede na dolgoletni trend (148 % BDP)', '2026-06-30', 'Obdobje podatkov: 2. četrtletje 2026', '<a href="https://fred.stlouisfed.org/series/NCBEILQ027S" target="_blank" rel="noopener">FRED (tržna vrednost delnic)</a>, <a href="https://fred.stlouisfed.org/series/GDP" target="_blank" rel="noopener">FRED (BDP)</a>', 'quarterly', '2026-11-30 12:00:00'),
('tobin', 'semafor', 'Ameriške delnice', 30, 'indicator', 'Tobinov Q', '', 2, 0, 2.12, 2.12, 'red', 'Povprečje od leta 1945: 0,97', '2026-06-30', 'Obdobje podatkov: 2. četrtletje 2026', '<a href="https://fred.stlouisfed.org/series/NCBEILQ027S" target="_blank" rel="noopener">FRED (tržna vrednost delnic)</a>, <a href="https://fred.stlouisfed.org/series/TNWMVBSNNCB" target="_blank" rel="noopener">FRED (neto vrednost podjetij)</a>', 'quarterly', '2026-11-30 12:00:00'),
('yieldCurve', 'semafor', 'Ameriške delnice', 40, 'indicator', 'Razlika med donosnostjo 10-letnih in 2-letnih obveznic', '%', 2, 1, 0.25, 0.29, 'amber', 'Razlika je bila nazadnje negativna 5. septembra 2024 (pred 27 meseci).', '2026-11-27', '', '<a href="https://fred.stlouisfed.org/series/T10Y2Y" target="_blank" rel="noopener">FRED (10-letne − 2-letne)</a>', 'daily', '2026-11-30 12:00:00'),
('sp500M2', 'semafor', 'Ameriške delnice', 50, 'indicator', 'S&P 500 glede na denarno maso M2', '', 3, 0, 0.305, 0.295, 'red', 'Razmerje je višje kot pri 91 % meritev v zadnjih desetih letih.', '2026-11-25', 'Indeks: 25. novembra 2026; M2: oktober 2026', '<a href="https://fred.stlouisfed.org/series/SP500" target="_blank" rel="noopener">FRED (S&amp;P 500)</a>, <a href="https://fred.stlouisfed.org/series/M2SL" target="_blank" rel="noopener">FRED (M2)</a>', 'daily', '2026-11-30 12:00:00'),
('vix', 'semafor', 'Ameriške delnice', 60, 'indicator', 'VIX: pričakovana nihajnost', '', 1, 0, 26.8, 35.9, 'green', 'Povprečna vrednost od leta 1990: 19,4', '2026-11-26', '', '<a href="https://fred.stlouisfed.org/series/VIXCLS" target="_blank" rel="noopener">FRED (VIX)</a>', 'daily', '2026-11-30 12:00:00'),
('highYield', 'semafor', 'Ameriške delnice', 70, 'indicator', 'Razmik donosnosti visokodonosnih obveznic', '%', 2, 0, 3.77, 3.76, 'amber', 'Mediana od 28. novembra 2023: 3,02 %', '2026-11-26', '', '<a href="https://fred.stlouisfed.org/series/BAMLH0A0HYM2" target="_blank" rel="noopener">FRED (ICE BofA US High Yield)</a>', 'daily', '2026-11-30 12:00:00'),
('nupl', 'semafor', 'Kriptotrg', 80, 'indicator', 'NUPL bitcoina', '', 2, 0, 0.11, 0.13, 'green', 'Območje: upanje in strah', '2026-11-29', '', '<a href="https://coinmetrics.io/community-network-data/" target="_blank" rel="noopener">Coin Metrics, Community API</a>', 'daily', '2026-11-30 12:00:00'),
('mayer', 'semafor', 'Kriptotrg', 90, 'indicator', 'Mayerjev multiplikator', '×', 2, 0, 0.83, 0.85, 'green', 'Mediana od leta 2011: 1,12 ×', '2026-11-29', '', '<a href="https://coinmetrics.io/community-network-data/" target="_blank" rel="noopener">Coin Metrics, Community API</a>', 'daily', '2026-11-30 12:00:00'),
('coinbasePremium', 'semafor', 'Kriptotrg', 100, 'indicator', 'Premija na borzi Coinbase', '%', 2, 1, -0.14, -0.15, 'green', 'Povprečje zadnjih 30 dni · zadnja dnevna vrednost: –0,12 %', '2026-11-29', '', '<a href="https://www.coinbase.com/advanced-trade/spot/BTC-USD" target="_blank" rel="noopener">Coinbase Exchange</a>, <a href="https://www.binance.com/en/trade/BTC_USDT" target="_blank" rel="noopener">Binance</a>', 'daily', '2026-11-30 12:00:00'),
('fearGreed', 'semafor', 'Kriptotrg', 110, 'indicator', 'Indeks strahu in pohlepa', 'od 100', 0, 0, 19.0, 11.0, 'green', 'Povprečje zadnjih 30 dni: 20', '2026-11-30', '', '<a href="https://alternative.me/crypto/fear-and-greed-index/" target="_blank" rel="noopener">alternative.me, Crypto Fear &amp; Greed Index</a>', 'daily', '2026-11-30 12:00:00'),
('fundingRate', 'semafor', 'Kriptotrg', 120, 'indicator', 'Stopnja financiranja terminskih pogodb', '% letno', 1, 1, 6.2, 6.6, 'green', 'Povprečje zadnjih 30 dni · zadnja dnevna vrednost: +6,2 % letno', '2026-11-29', '', '<a href="https://www.binance.com/en/futures/funding-history/perpetual/funding-fee-history" target="_blank" rel="noopener">Binance (stopnja financiranja BTCUSDT)</a>', 'daily', '2026-11-30 12:00:00'),
('etfFlows', 'semafor', 'Kriptotrg', 130, 'indicator', 'Tokovi v ameriške ETF-je na bitcoin', 'mrd USD', 2, 1, -5.7, -3.92, 'green', 'Seštevek zadnjih 30 dni · od 11. januarja 2024 skupaj +52,0 mrd USD', '2026-11-25', '', '<a href="https://www.theblock.co/data/etfs/spot-bitcoin-etf-flows" target="_blank" rel="noopener">The Block, Spot Bitcoin ETF Flows</a>', 'daily', '2026-11-30 12:00:00'),
('ssr', 'semafor', 'Kriptotrg', 140, 'indicator', 'Razmerje med bitcoinom in stabilnimi kovanci', '', 1, 0, 4.3, 4.4, 'green', 'Razmerje je višje kot pri 19 % meritev v zadnjih štirih letih.', '2026-11-29', '', '<a href="https://coinmetrics.io/community-network-data/" target="_blank" rel="noopener">Coin Metrics, Community API</a>, <a href="https://defillama.com/stablecoins" target="_blank" rel="noopener">DefiLlama, Stablecoins</a>', 'daily', '2026-11-30 12:00:00'),
('mvrvZ', 'semafor', 'Kriptotrg', 150, 'indicator', 'Z-vrednost MVRV za bitcoin', '', 2, 0, 0.22, 0.26, 'green', 'Vrhovi ciklov po tem izračunu: 10,7 (2013), 10,1 (2017), 7,2 (2021) in 3,4 (2024)', '2026-11-29', '', '<a href="https://coinmetrics.io/community-network-data/" target="_blank" rel="noopener">Coin Metrics, Community API</a>', 'daily', '2026-11-30 12:00:00'),
('goldReal', 'semafor', 'Zlato', 160, 'indicator', 'Cena zlata, prilagojena inflaciji', 'USD', 0, 0, 3667.0, 3637.0, 'red', 'Cena je višja kot pri 97 % meritev od leta 1968, tudi po upoštevanju inflacije.', '2026-11-27', 'Cena: 27. novembra 2026; CPI: oktober 2026', '<a href="https://www.lbma.org.uk/prices-and-data/precious-metal-prices" target="_blank" rel="noopener">LBMA (do 28. septembra 2026)</a>, <a href="https://www.binance.com/en/futures/XAUUSDT" target="_blank" rel="noopener">Binance, pogodbi XAUUSDT in XAGUSDT (od 28. septembra 2026)</a>, <a href="https://fred.stlouisfed.org/series/CPIAUCSL" target="_blank" rel="noopener">FRED (CPI)</a>', 'daily', '2026-11-30 12:00:00'),
('goldM2', 'semafor', 'Zlato', 170, 'indicator', 'Zlato glede na denarno maso M2', '', 3, 0, 0.156, 0.155, 'amber', 'Razmerje je višje kot pri 80 % meritev od leta 1968.', '2026-11-27', 'Cena: 27. novembra 2026; M2: oktober 2026', '<a href="https://www.lbma.org.uk/prices-and-data/precious-metal-prices" target="_blank" rel="noopener">LBMA (do 28. septembra 2026)</a>, <a href="https://www.binance.com/en/futures/XAUUSDT" target="_blank" rel="noopener">Binance, pogodbi XAUUSDT in XAGUSDT (od 28. septembra 2026)</a>, <a href="https://fred.stlouisfed.org/series/M2SL" target="_blank" rel="noopener">FRED (M2)</a>', 'daily', '2026-11-30 12:00:00'),
('goldSilver', 'semafor', 'Zlato', 180, 'indicator', 'Razmerje med cenama zlata in srebra', '', 1, 0, 83.5, 84.1, 'amber', 'Mediana od leta 1968: 61,6', '2026-11-27', '', '<a href="https://www.lbma.org.uk/prices-and-data/precious-metal-prices" target="_blank" rel="noopener">LBMA (do 28. septembra 2026)</a>, <a href="https://www.binance.com/en/futures/XAUUSDT" target="_blank" rel="noopener">Binance, pogodbi XAUUSDT in XAGUSDT (od 28. septembra 2026)</a>', 'daily', '2026-11-30 12:00:00'),
('goldTrend', 'semafor', 'Zlato', 190, 'indicator', 'Odmik cene zlata od 200-dnevnega povprečja', '%', 1, 1, -16.4, -17.6, 'green', 'Odmik je višji kot pri 1 % meritev od leta 1969.', '2026-11-27', '', '<a href="https://www.lbma.org.uk/prices-and-data/precious-metal-prices" target="_blank" rel="noopener">LBMA (do 28. septembra 2026)</a>, <a href="https://www.binance.com/en/futures/XAUUSDT" target="_blank" rel="noopener">Binance, pogodbi XAUUSDT in XAGUSDT (od 28. septembra 2026)</a>', 'daily', '2026-11-30 12:00:00'),
('sbitopM2', 'semafor', 'Slovenske delnice', 200, 'indicator', 'SBITOP glede na denarno maso M2 evrskega območja', '', 1, 0, 176.3, 177.0, 'red', 'Razmerje je višje kot pri 93 % meritev v zadnjih desetih letih.', '2026-11-27', 'Indeks: 27. novembra 2026; M2: oktober 2026', '<a href="https://ljse.si/si/indeks-366/365?isin=SI0026109882" target="_blank" rel="noopener">Ljubljanska borza</a>, <a href="https://data.ecb.europa.eu/data/datasets/BSI" target="_blank" rel="noopener">Evropska centralna banka (M2)</a>', 'daily', '2026-11-30 12:00:00'),
('sbitopGdp', 'semafor', 'Slovenske delnice', 210, 'indicator', 'SBITOP glede na BDP Slovenije', '', 1, 0, 38.8, 38.9, 'red', 'Razmerje je višje kot pri 91 % meritev v zadnjih desetih letih.', '2026-11-27', 'Indeks: 27. novembra 2026; BDP: štiri četrtletja do vključno 3. četrtletja 2026', '<a href="https://ljse.si/si/indeks-366/365?isin=SI0026109882" target="_blank" rel="noopener">Ljubljanska borza</a>, <a href="https://ec.europa.eu/eurostat/databrowser/view/namq_10_gdp/default/table" target="_blank" rel="noopener">Eurostat (BDP)</a>', 'daily', '2026-11-30 12:00:00'),
('sbitopTrend', 'semafor', 'Slovenske delnice', 220, 'indicator', 'Odmik indeksa SBITOP od 200-dnevnega povprečja', '%', 1, 1, -3.8, -3.6, 'green', 'Odmik je višji kot pri 11 % meritev v zadnjih desetih letih.', '2026-11-27', '', '<a href="https://ljse.si/si/indeks-366/365?isin=SI0026109882" target="_blank" rel="noopener">Ljubljanska borza</a>', 'daily', '2026-11-30 12:00:00'),
('siSpread', 'semafor', 'Slovenske delnice', 230, 'indicator', 'Razmik donosnosti slovenskih in nemških 10-letnih obveznic', '%', 2, 0, 0.57, 0.57, 'green', 'Razmik je nižji kot pri 66 % mesecev od uvedbe evra · Slovenija 3,99 %, Nemčija 3,42 %', '2026-10-31', 'Mesečno povprečje: oktober 2026', '<a href="https://data.ecb.europa.eu/data/datasets/IRS" target="_blank" rel="noopener">Evropska centralna banka (10-letne donosnosti)</a>', 'monthly', '2026-11-30 12:00:00');

INSERT INTO dataset_points (dataset_id, d, value) SELECT id, p.d, p.v FROM datasets JOIN (
SELECT '2024-12-02' d, 90 v
UNION ALL SELECT '2024-12-09' d, 88 v
UNION ALL SELECT '2024-12-16' d, 87 v
UNION ALL SELECT '2024-12-23' d, 79 v
UNION ALL SELECT '2024-12-30' d, 76 v
UNION ALL SELECT '2025-01-06' d, 81 v
UNION ALL SELECT '2025-01-13' d, 75 v
UNION ALL SELECT '2025-01-20' d, 84 v
UNION ALL SELECT '2025-01-27' d, 82 v
UNION ALL SELECT '2025-02-03' d, 79 v
UNION ALL SELECT '2025-02-10' d, 85 v
UNION ALL SELECT '2025-02-17' d, 86 v
UNION ALL SELECT '2025-02-24' d, 78 v
UNION ALL SELECT '2025-03-03' d, 72 v
UNION ALL SELECT '2025-03-10' d, 64 v
UNION ALL SELECT '2025-03-17' d, 69 v
UNION ALL SELECT '2025-03-24' d, 74 v
UNION ALL SELECT '2025-03-31' d, 62 v
UNION ALL SELECT '2025-04-07' d, 55 v
UNION ALL SELECT '2025-04-14' d, 56 v
UNION ALL SELECT '2025-04-21' d, 54 v
UNION ALL SELECT '2025-04-28' d, 58 v
UNION ALL SELECT '2025-05-05' d, 60 v
UNION ALL SELECT '2025-05-12' d, 70 v
UNION ALL SELECT '2025-05-19' d, 69 v
UNION ALL SELECT '2025-05-26' d, 64 v
UNION ALL SELECT '2025-06-02' d, 67 v
UNION ALL SELECT '2025-06-09' d, 72 v
UNION ALL SELECT '2025-06-16' d, 71 v
UNION ALL SELECT '2025-06-23' d, 70 v
UNION ALL SELECT '2025-06-30' d, 75 v
UNION ALL SELECT '2025-07-07' d, 77 v
UNION ALL SELECT '2025-07-14' d, 75 v
UNION ALL SELECT '2025-07-21' d, 77 v
UNION ALL SELECT '2025-07-28' d, 81 v
UNION ALL SELECT '2025-08-04' d, 74 v
UNION ALL SELECT '2025-08-11' d, 77 v
UNION ALL SELECT '2025-08-18' d, 79 v
UNION ALL SELECT '2025-08-25' d, 81 v
UNION ALL SELECT '2025-09-01' d, 78 v
UNION ALL SELECT '2025-09-08' d, 80 v
UNION ALL SELECT '2025-09-15' d, 82 v
UNION ALL SELECT '2025-09-22' d, 83 v
UNION ALL SELECT '2025-09-29' d, 82 v
UNION ALL SELECT '2025-10-06' d, 81 v
UNION ALL SELECT '2025-10-13' d, 70 v
UNION ALL SELECT '2025-10-20' d, 74 v
UNION ALL SELECT '2025-10-27' d, 82 v
UNION ALL SELECT '2025-11-03' d, 75 v
UNION ALL SELECT '2025-11-10' d, 75 v
UNION ALL SELECT '2025-11-17' d, 69 v
UNION ALL SELECT '2025-11-24' d, 69 v
UNION ALL SELECT '2025-12-01' d, 76 v
UNION ALL SELECT '2025-12-08' d, 77 v
UNION ALL SELECT '2025-12-15' d, 77 v
UNION ALL SELECT '2025-12-22' d, 80 v
UNION ALL SELECT '2025-12-29' d, 80 v
UNION ALL SELECT '2026-01-05' d, 81 v
UNION ALL SELECT '2026-01-12' d, 83 v
UNION ALL SELECT '2026-01-19' d, 81 v
UNION ALL SELECT '2026-01-26' d, 83 v
UNION ALL SELECT '2026-02-02' d, 79 v
UNION ALL SELECT '2026-02-09' d, 77 v
UNION ALL SELECT '2026-02-16' d, 72 v
UNION ALL SELECT '2026-02-23' d, 72 v
UNION ALL SELECT '2026-03-02' d, 71 v
UNION ALL SELECT '2026-03-09' d, 65 v
UNION ALL SELECT '2026-03-16' d, 64 v
UNION ALL SELECT '2026-03-23' d, 65 v
UNION ALL SELECT '2026-03-30' d, 60 v
UNION ALL SELECT '2026-04-06' d, 69 v
UNION ALL SELECT '2026-04-13' d, 74 v
UNION ALL SELECT '2026-04-20' d, 76 v
UNION ALL SELECT '2026-04-27' d, 78 v
UNION ALL SELECT '2026-05-04' d, 80 v
UNION ALL SELECT '2026-05-11' d, 80 v
UNION ALL SELECT '2026-05-18' d, 79 v
UNION ALL SELECT '2026-05-25' d, 83 v
UNION ALL SELECT '2026-06-01' d, 85 v
UNION ALL SELECT '2026-06-08' d, 81 v
UNION ALL SELECT '2026-06-15' d, 86 v
UNION ALL SELECT '2026-06-22' d, 86 v
UNION ALL SELECT '2026-06-29' d, 82 v
UNION ALL SELECT '2026-07-06' d, 86 v
UNION ALL SELECT '2026-07-13' d, 84 v
UNION ALL SELECT '2026-07-20' d, 83 v
UNION ALL SELECT '2026-07-27' d, 80 v
UNION ALL SELECT '2026-08-03' d, 83 v
UNION ALL SELECT '2026-08-10' d, 86 v
UNION ALL SELECT '2026-08-17' d, 86 v
UNION ALL SELECT '2026-08-24' d, 86 v
UNION ALL SELECT '2026-08-31' d, 88 v
UNION ALL SELECT '2026-09-07' d, 87 v
UNION ALL SELECT '2026-09-14' d, 87 v
UNION ALL SELECT '2026-09-21' d, 90 v
UNION ALL SELECT '2026-09-28' d, 86 v
UNION ALL SELECT '2026-10-05' d, 78 v
UNION ALL SELECT '2026-10-12' d, 78 v
UNION ALL SELECT '2026-10-19' d, 75 v
UNION ALL SELECT '2026-10-26' d, 71 v
UNION ALL SELECT '2026-11-02' d, 73 v
UNION ALL SELECT '2026-11-09' d, 64 v
UNION ALL SELECT '2026-11-16' d, 67 v
UNION ALL SELECT '2026-11-23' d, 61 v
UNION ALL SELECT '2026-11-30' d, 63 v
) p WHERE dkey = 'temp-us';

INSERT INTO dataset_points (dataset_id, d, value) SELECT id, p.d, p.v FROM datasets JOIN (
SELECT '2024-12-02' d, 86 v
UNION ALL SELECT '2024-12-09' d, 88 v
UNION ALL SELECT '2024-12-16' d, 89 v
UNION ALL SELECT '2024-12-23' d, 77 v
UNION ALL SELECT '2024-12-30' d, 70 v
UNION ALL SELECT '2025-01-06' d, 70 v
UNION ALL SELECT '2025-01-13' d, 57 v
UNION ALL SELECT '2025-01-20' d, 64 v
UNION ALL SELECT '2025-01-27' d, 67 v
UNION ALL SELECT '2025-02-03' d, 63 v
UNION ALL SELECT '2025-02-10' d, 61 v
UNION ALL SELECT '2025-02-17' d, 60 v
UNION ALL SELECT '2025-02-24' d, 47 v
UNION ALL SELECT '2025-03-03' d, 36 v
UNION ALL SELECT '2025-03-10' d, 27 v
UNION ALL SELECT '2025-03-17' d, 32 v
UNION ALL SELECT '2025-03-24' d, 35 v
UNION ALL SELECT '2025-03-31' d, 34 v
UNION ALL SELECT '2025-04-07' d, 31 v
UNION ALL SELECT '2025-04-14' d, 36 v
UNION ALL SELECT '2025-04-21' d, 38 v
UNION ALL SELECT '2025-04-28' d, 49 v
UNION ALL SELECT '2025-05-05' d, 52 v
UNION ALL SELECT '2025-05-12' d, 61 v
UNION ALL SELECT '2025-05-19' d, 65 v
UNION ALL SELECT '2025-05-26' d, 67 v
UNION ALL SELECT '2025-06-02' d, 63 v
UNION ALL SELECT '2025-06-09' d, 64 v
UNION ALL SELECT '2025-06-16' d, 64 v
UNION ALL SELECT '2025-06-23' d, 56 v
UNION ALL SELECT '2025-06-30' d, 63 v
UNION ALL SELECT '2025-07-07' d, 65 v
UNION ALL SELECT '2025-07-14' d, 71 v
UNION ALL SELECT '2025-07-21' d, 73 v
UNION ALL SELECT '2025-07-28' d, 76 v
UNION ALL SELECT '2025-08-04' d, 69 v
UNION ALL SELECT '2025-08-11' d, 68 v
UNION ALL SELECT '2025-08-18' d, 60 v
UNION ALL SELECT '2025-08-25' d, 50 v
UNION ALL SELECT '2025-09-01' d, 49 v
UNION ALL SELECT '2025-09-08' d, 54 v
UNION ALL SELECT '2025-09-15' d, 57 v
UNION ALL SELECT '2025-09-22' d, 57 v
UNION ALL SELECT '2025-09-29' d, 57 v
UNION ALL SELECT '2025-10-06' d, 71 v
UNION ALL SELECT '2025-10-13' d, 59 v
UNION ALL SELECT '2025-10-20' d, 52 v
UNION ALL SELECT '2025-10-27' d, 58 v
UNION ALL SELECT '2025-11-03' d, 45 v
UNION ALL SELECT '2025-11-10' d, 33 v
UNION ALL SELECT '2025-11-17' d, 25 v
UNION ALL SELECT '2025-11-24' d, 24 v
UNION ALL SELECT '2025-12-01' d, 24 v
UNION ALL SELECT '2025-12-08' d, 25 v
UNION ALL SELECT '2025-12-15' d, 24 v
UNION ALL SELECT '2025-12-22' d, 29 v
UNION ALL SELECT '2025-12-29' d, 27 v
UNION ALL SELECT '2026-01-05' d, 33 v
UNION ALL SELECT '2026-01-12' d, 30 v
UNION ALL SELECT '2026-01-19' d, 36 v
UNION ALL SELECT '2026-01-26' d, 27 v
UNION ALL SELECT '2026-02-02' d, 20 v
UNION ALL SELECT '2026-02-09' d, 14 v
UNION ALL SELECT '2026-02-16' d, 11 v
UNION ALL SELECT '2026-02-23' d, 9 v
UNION ALL SELECT '2026-03-02' d, 16 v
UNION ALL SELECT '2026-03-09' d, 19 v
UNION ALL SELECT '2026-03-16' d, 27 v
UNION ALL SELECT '2026-03-23' d, 24 v
UNION ALL SELECT '2026-03-30' d, 20 v
UNION ALL SELECT '2026-04-06' d, 21 v
UNION ALL SELECT '2026-04-13' d, 22 v
UNION ALL SELECT '2026-04-20' d, 30 v
UNION ALL SELECT '2026-04-27' d, 38 v
UNION ALL SELECT '2026-05-04' d, 39 v
UNION ALL SELECT '2026-05-11' d, 40 v
UNION ALL SELECT '2026-05-18' d, 28 v
UNION ALL SELECT '2026-05-25' d, 25 v
UNION ALL SELECT '2026-06-01' d, 22 v
UNION ALL SELECT '2026-06-08' d, 13 v
UNION ALL SELECT '2026-06-15' d, 16 v
UNION ALL SELECT '2026-06-22' d, 15 v
UNION ALL SELECT '2026-06-29' d, 11 v
UNION ALL SELECT '2026-07-06' d, 17 v
UNION ALL SELECT '2026-07-13' d, 20 v
UNION ALL SELECT '2026-07-20' d, 25 v
UNION ALL SELECT '2026-07-27' d, 28 v
UNION ALL SELECT '2026-08-03' d, 30 v
UNION ALL SELECT '2026-08-10' d, 30 v
UNION ALL SELECT '2026-08-17' d, 31 v
UNION ALL SELECT '2026-08-24' d, 52 v
UNION ALL SELECT '2026-08-31' d, 52 v
UNION ALL SELECT '2026-09-07' d, 54 v
UNION ALL SELECT '2026-09-14' d, 41 v
UNION ALL SELECT '2026-09-21' d, 55 v
UNION ALL SELECT '2026-09-28' d, 53 v
UNION ALL SELECT '2026-10-05' d, 50 v
UNION ALL SELECT '2026-10-12' d, 46 v
UNION ALL SELECT '2026-10-19' d, 42 v
UNION ALL SELECT '2026-10-26' d, 36 v
UNION ALL SELECT '2026-11-02' d, 32 v
UNION ALL SELECT '2026-11-09' d, 29 v
UNION ALL SELECT '2026-11-16' d, 22 v
UNION ALL SELECT '2026-11-23' d, 18 v
UNION ALL SELECT '2026-11-30' d, 17 v
) p WHERE dkey = 'temp-crypto';

INSERT INTO dataset_points (dataset_id, d, value) SELECT id, p.d, p.v FROM datasets JOIN (
SELECT '2024-12-02' d, 83 v
UNION ALL SELECT '2024-12-09' d, 82 v
UNION ALL SELECT '2024-12-16' d, 82 v
UNION ALL SELECT '2024-12-23' d, 80 v
UNION ALL SELECT '2024-12-30' d, 80 v
UNION ALL SELECT '2025-01-06' d, 80 v
UNION ALL SELECT '2025-01-13' d, 82 v
UNION ALL SELECT '2025-01-20' d, 83 v
UNION ALL SELECT '2025-01-27' d, 84 v
UNION ALL SELECT '2025-02-03' d, 87 v
UNION ALL SELECT '2025-02-10' d, 88 v
UNION ALL SELECT '2025-02-17' d, 88 v
UNION ALL SELECT '2025-02-24' d, 89 v
UNION ALL SELECT '2025-03-03' d, 87 v
UNION ALL SELECT '2025-03-10' d, 87 v
UNION ALL SELECT '2025-03-17' d, 89 v
UNION ALL SELECT '2025-03-24' d, 89 v
UNION ALL SELECT '2025-03-31' d, 91 v
UNION ALL SELECT '2025-04-07' d, 89 v
UNION ALL SELECT '2025-04-14' d, 92 v
UNION ALL SELECT '2025-04-21' d, 93 v
UNION ALL SELECT '2025-04-28' d, 92 v
UNION ALL SELECT '2025-05-05' d, 92 v
UNION ALL SELECT '2025-05-12' d, 91 v
UNION ALL SELECT '2025-05-19' d, 91 v
UNION ALL SELECT '2025-05-26' d, 92 v
UNION ALL SELECT '2025-06-02' d, 93 v
UNION ALL SELECT '2025-06-09' d, 91 v
UNION ALL SELECT '2025-06-16' d, 92 v
UNION ALL SELECT '2025-06-23' d, 92 v
UNION ALL SELECT '2025-06-30' d, 90 v
UNION ALL SELECT '2025-07-07' d, 90 v
UNION ALL SELECT '2025-07-14' d, 89 v
UNION ALL SELECT '2025-07-21' d, 90 v
UNION ALL SELECT '2025-07-28' d, 87 v
UNION ALL SELECT '2025-08-04' d, 90 v
UNION ALL SELECT '2025-08-11' d, 89 v
UNION ALL SELECT '2025-08-18' d, 87 v
UNION ALL SELECT '2025-08-25' d, 87 v
UNION ALL SELECT '2025-09-01' d, 89 v
UNION ALL SELECT '2025-09-08' d, 92 v
UNION ALL SELECT '2025-09-15' d, 92 v
UNION ALL SELECT '2025-09-22' d, 92 v
UNION ALL SELECT '2025-09-29' d, 91 v
UNION ALL SELECT '2025-10-06' d, 92 v
UNION ALL SELECT '2025-10-13' d, 93 v
UNION ALL SELECT '2025-10-20' d, 94 v
UNION ALL SELECT '2025-10-27' d, 93 v
UNION ALL SELECT '2025-11-03' d, 92 v
UNION ALL SELECT '2025-11-10' d, 93 v
UNION ALL SELECT '2025-11-17' d, 92 v
UNION ALL SELECT '2025-11-24' d, 92 v
UNION ALL SELECT '2025-12-01' d, 90 v
UNION ALL SELECT '2025-12-08' d, 88 v
UNION ALL SELECT '2025-12-15' d, 87 v
UNION ALL SELECT '2025-12-22' d, 85 v
UNION ALL SELECT '2025-12-29' d, 83 v
UNION ALL SELECT '2026-01-05' d, 84 v
UNION ALL SELECT '2026-01-12' d, 82 v
UNION ALL SELECT '2026-01-19' d, 81 v
UNION ALL SELECT '2026-01-26' d, 80 v
UNION ALL SELECT '2026-02-02' d, 83 v
UNION ALL SELECT '2026-02-09' d, 86 v
UNION ALL SELECT '2026-02-16' d, 87 v
UNION ALL SELECT '2026-02-23' d, 85 v
UNION ALL SELECT '2026-03-02' d, 84 v
UNION ALL SELECT '2026-03-09' d, 85 v
UNION ALL SELECT '2026-03-16' d, 86 v
UNION ALL SELECT '2026-03-23' d, 82 v
UNION ALL SELECT '2026-03-30' d, 82 v
UNION ALL SELECT '2026-04-06' d, 84 v
UNION ALL SELECT '2026-04-13' d, 83 v
UNION ALL SELECT '2026-04-20' d, 83 v
UNION ALL SELECT '2026-04-27' d, 81 v
UNION ALL SELECT '2026-05-04' d, 81 v
UNION ALL SELECT '2026-05-11' d, 80 v
UNION ALL SELECT '2026-05-18' d, 76 v
UNION ALL SELECT '2026-05-25' d, 74 v
UNION ALL SELECT '2026-06-01' d, 71 v
UNION ALL SELECT '2026-06-08' d, 69 v
UNION ALL SELECT '2026-06-15' d, 68 v
UNION ALL SELECT '2026-06-22' d, 64 v
UNION ALL SELECT '2026-06-29' d, 64 v
UNION ALL SELECT '2026-07-06' d, 64 v
UNION ALL SELECT '2026-07-13' d, 64 v
UNION ALL SELECT '2026-07-20' d, 64 v
UNION ALL SELECT '2026-07-27' d, 64 v
UNION ALL SELECT '2026-08-03' d, 64 v
UNION ALL SELECT '2026-08-10' d, 68 v
UNION ALL SELECT '2026-08-17' d, 70 v
UNION ALL SELECT '2026-08-24' d, 77 v
UNION ALL SELECT '2026-08-31' d, 73 v
UNION ALL SELECT '2026-09-07' d, 69 v
UNION ALL SELECT '2026-09-14' d, 67 v
UNION ALL SELECT '2026-09-21' d, 66 v
UNION ALL SELECT '2026-09-28' d, 65 v
UNION ALL SELECT '2026-10-05' d, 64 v
UNION ALL SELECT '2026-10-12' d, 65 v
UNION ALL SELECT '2026-10-19' d, 67 v
UNION ALL SELECT '2026-10-26' d, 66 v
UNION ALL SELECT '2026-11-02' d, 67 v
UNION ALL SELECT '2026-11-09' d, 69 v
UNION ALL SELECT '2026-11-16' d, 68 v
UNION ALL SELECT '2026-11-23' d, 67 v
UNION ALL SELECT '2026-11-30' d, 67 v
) p WHERE dkey = 'temp-gold';

INSERT INTO dataset_points (dataset_id, d, value) SELECT id, p.d, p.v FROM datasets JOIN (
SELECT '2024-12-02' d, 64 v
UNION ALL SELECT '2024-12-09' d, 63 v
UNION ALL SELECT '2024-12-16' d, 62 v
UNION ALL SELECT '2024-12-23' d, 61 v
UNION ALL SELECT '2024-12-30' d, 61 v
UNION ALL SELECT '2025-01-06' d, 64 v
UNION ALL SELECT '2025-01-13' d, 67 v
UNION ALL SELECT '2025-01-20' d, 76 v
UNION ALL SELECT '2025-01-27' d, 77 v
UNION ALL SELECT '2025-02-03' d, 81 v
UNION ALL SELECT '2025-02-10' d, 83 v
UNION ALL SELECT '2025-02-17' d, 84 v
UNION ALL SELECT '2025-02-24' d, 84 v
UNION ALL SELECT '2025-03-03' d, 84 v
UNION ALL SELECT '2025-03-10' d, 82 v
UNION ALL SELECT '2025-03-17' d, 82 v
UNION ALL SELECT '2025-03-24' d, 81 v
UNION ALL SELECT '2025-03-31' d, 81 v
UNION ALL SELECT '2025-04-07' d, 64 v
UNION ALL SELECT '2025-04-14' d, 75 v
UNION ALL SELECT '2025-04-21' d, 75 v
UNION ALL SELECT '2025-04-28' d, 77 v
UNION ALL SELECT '2025-05-05' d, 80 v
UNION ALL SELECT '2025-05-12' d, 82 v
UNION ALL SELECT '2025-05-19' d, 85 v
UNION ALL SELECT '2025-05-26' d, 85 v
UNION ALL SELECT '2025-06-02' d, 84 v
UNION ALL SELECT '2025-06-09' d, 86 v
UNION ALL SELECT '2025-06-16' d, 86 v
UNION ALL SELECT '2025-06-23' d, 84 v
UNION ALL SELECT '2025-06-30' d, 86 v
UNION ALL SELECT '2025-07-07' d, 90 v
UNION ALL SELECT '2025-07-14' d, 90 v
UNION ALL SELECT '2025-07-21' d, 90 v
UNION ALL SELECT '2025-07-28' d, 92 v
UNION ALL SELECT '2025-08-04' d, 87 v
UNION ALL SELECT '2025-08-11' d, 87 v
UNION ALL SELECT '2025-08-18' d, 88 v
UNION ALL SELECT '2025-08-25' d, 86 v
UNION ALL SELECT '2025-09-01' d, 85 v
UNION ALL SELECT '2025-09-08' d, 88 v
UNION ALL SELECT '2025-09-15' d, 86 v
UNION ALL SELECT '2025-09-22' d, 85 v
UNION ALL SELECT '2025-09-29' d, 85 v
UNION ALL SELECT '2025-10-06' d, 84 v
UNION ALL SELECT '2025-10-13' d, 80 v
UNION ALL SELECT '2025-10-20' d, 80 v
UNION ALL SELECT '2025-10-27' d, 80 v
UNION ALL SELECT '2025-11-03' d, 80 v
UNION ALL SELECT '2025-11-10' d, 76 v
UNION ALL SELECT '2025-11-17' d, 76 v
UNION ALL SELECT '2025-11-24' d, 73 v
UNION ALL SELECT '2025-12-01' d, 74 v
UNION ALL SELECT '2025-12-08' d, 76 v
UNION ALL SELECT '2025-12-15' d, 75 v
UNION ALL SELECT '2025-12-22' d, 76 v
UNION ALL SELECT '2025-12-29' d, 76 v
UNION ALL SELECT '2026-01-05' d, 81 v
UNION ALL SELECT '2026-01-12' d, 89 v
UNION ALL SELECT '2026-01-19' d, 88 v
UNION ALL SELECT '2026-01-26' d, 89 v
UNION ALL SELECT '2026-02-02' d, 91 v
UNION ALL SELECT '2026-02-09' d, 91 v
UNION ALL SELECT '2026-02-16' d, 95 v
UNION ALL SELECT '2026-02-23' d, 95 v
UNION ALL SELECT '2026-03-02' d, 92 v
UNION ALL SELECT '2026-03-09' d, 87 v
UNION ALL SELECT '2026-03-16' d, 90 v
UNION ALL SELECT '2026-03-23' d, 84 v
UNION ALL SELECT '2026-03-30' d, 82 v
UNION ALL SELECT '2026-04-06' d, 81 v
UNION ALL SELECT '2026-04-13' d, 86 v
UNION ALL SELECT '2026-04-20' d, 89 v
UNION ALL SELECT '2026-04-27' d, 88 v
UNION ALL SELECT '2026-05-04' d, 87 v
UNION ALL SELECT '2026-05-11' d, 87 v
UNION ALL SELECT '2026-05-18' d, 87 v
UNION ALL SELECT '2026-05-25' d, 86 v
UNION ALL SELECT '2026-06-01' d, 85 v
UNION ALL SELECT '2026-06-08' d, 84 v
UNION ALL SELECT '2026-06-15' d, 88 v
UNION ALL SELECT '2026-06-22' d, 87 v
UNION ALL SELECT '2026-06-29' d, 84 v
UNION ALL SELECT '2026-07-06' d, 91 v
UNION ALL SELECT '2026-07-13' d, 92 v
UNION ALL SELECT '2026-07-20' d, 93 v
UNION ALL SELECT '2026-07-27' d, 94 v
UNION ALL SELECT '2026-08-03' d, 93 v
UNION ALL SELECT '2026-08-10' d, 92 v
UNION ALL SELECT '2026-08-17' d, 90 v
UNION ALL SELECT '2026-08-24' d, 88 v
UNION ALL SELECT '2026-08-31' d, 88 v
UNION ALL SELECT '2026-09-07' d, 86 v
UNION ALL SELECT '2026-09-14' d, 85 v
UNION ALL SELECT '2026-09-21' d, 80 v
UNION ALL SELECT '2026-09-28' d, 78 v
UNION ALL SELECT '2026-10-05' d, 70 v
UNION ALL SELECT '2026-10-12' d, 76 v
UNION ALL SELECT '2026-10-19' d, 74 v
UNION ALL SELECT '2026-10-26' d, 69 v
UNION ALL SELECT '2026-11-02' d, 69 v
UNION ALL SELECT '2026-11-09' d, 67 v
UNION ALL SELECT '2026-11-16' d, 61 v
UNION ALL SELECT '2026-11-23' d, 57 v
UNION ALL SELECT '2026-11-30' d, 57 v
) p WHERE dkey = 'temp-si';

-- /semafor: numbers become {{data:…}} placeholders. Applied only if the page is still exactly the 30. 11. 2026 version
-- (checked: production = local on 2026-12-18); otherwise nothing changes and the page keeps its fixed numbers.
UPDATE content SET body = '<section class="hero is-dark is-photo">\n<img class="section-photo" fetchpriority="high" src="/uploads/2026/12/stock-semafor-borzna-tabla.webp" alt="" data-media-id="239" width="1024" height="683">\n<p class="eyebrow">Tržni semafor</p>\n<h1>Kje so trenutno finančni trgi?</h1>\n<p class="lead">Triindvajset kazalnikov za ameriške delnice, kriptotrg, zlato in slovenske delnice. Pregled združuje podatke o vrednotenju, trendih in razpoloženju ter jih postavlja v zgodovinski kontekst. Barva vsakega kazalnika je določena po merilih, navedenih na kartici.</p>\n<p><strong>Datum pregleda: {{data:reviewed semafor}}.</strong> Datumi posameznih podatkov so navedeni ob virih.</p>\n</section>\n\n<section class="is-cream">\n<p class="eyebrow">Temperatura trgov</p>\n<h2>Kje so trgi na lestvici od 0 do 100?</h2>\n<ul class="gauges">\n<li><a href="#trg-zda"><span class="gauge-label">Ameriške delnice</span><span class="gauge is-{{data:temp-us zone}}" style="--value: {{data:temp-us number}}"><strong>{{data:temp-us number}}</strong></span><small>{{data:temp-us note}} · prejšnji teden {{data:temp-us prev}}</small><small>7 kazalnikov</small></a></li>\n<li><a href="#trg-kripto"><span class="gauge-label">Kriptotrg</span><span class="gauge is-{{data:temp-crypto zone}}" style="--value: {{data:temp-crypto number}}"><strong>{{data:temp-crypto number}}</strong></span><small>{{data:temp-crypto note}} · prejšnji teden {{data:temp-crypto prev}}</small><small>8 kazalnikov</small></a></li>\n<li><a href="#trg-zlato"><span class="gauge-label">Zlato</span><span class="gauge is-{{data:temp-gold zone}}" style="--value: {{data:temp-gold number}}"><strong>{{data:temp-gold number}}</strong></span><small>{{data:temp-gold note}} · prejšnji teden {{data:temp-gold prev}}</small><small>4 kazalniki</small></a></li>\n<li><a href="#trg-slovenija"><span class="gauge-label">Slovenske delnice</span><span class="gauge is-{{data:temp-si zone}}" style="--value: {{data:temp-si number}}"><strong>{{data:temp-si number}}</strong></span><small>{{data:temp-si note}} · prejšnji teden {{data:temp-si prev}}</small><small>4 kazalniki</small></a></li>\n</ul>\n<p>Temperatura trga povzema položaj kazalnikov na lestvici od 0 do 100. <a href="#izracun">Način izračuna je pojasnjen na dnu strani.</a></p>\n</section>\n\n<section id="trg-zda">\n<p class="eyebrow">Ameriške delnice</p>\n<h2>Sedem kazalnikov za ameriški delniški trg</h2>\n<div class="indicator-grid">\n<article class="indicator is-{{data:cape zone}}" id="cape">\n<h3>Shillerjev CAPE</h3>\n<p class="value">{{data:cape}}</p>\n<p>{{data:cape badge}} prejšnji teden {{data:cape prev}}</p>\n<p>{{data:cape note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Razmerje med ceno indeksa S&amp;P 500 in povprečnim dobičkom podjetij v zadnjih desetih letih, prilagojenim inflaciji. Višje razmerje pomeni višjo ceno glede na dolgoročne dobičke podjetij.</p><p><strong>Razvrstitev:</strong> Rdeče: 30 × ali več. Rumeno: od 20 × do manj kot 30 ×. Zeleno: manj kot 20 ×.</p></details>\n</article>\n<article class="indicator is-{{data:buffett zone}}" id="buffett">\n<h3>Buffettov kazalnik</h3>\n<p class="value">{{data:buffett}}</p>\n<p>{{data:buffett badge}} prejšnji teden {{data:buffett prev}}</p>\n<p>{{data:buffett note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Razmerje med tržno vrednostjo delnic ameriških nefinančnih podjetij in nominalnim bruto domačim proizvodom (BDP). Kaže velikost tega dela delniškega trga v primerjavi z ameriškim gospodarstvom. Razmerje od leta 1947 dolgoročno raste, v povprečju za 1,8 % na leto, zato barvo določa odmik od te trendne črte in ne sama vrednost. Ob vrhu leta 2000 je bil odmik +75 %, ob vrhu leta 2021 +60 %.</p><p><strong>Razvrstitev:</strong> Rdeče: +40 % glede na trend ali več. Rumeno: od +10 % do manj kot +40 %. Zeleno: manj kot +10 %.</p></details>\n</article>\n<article class="indicator is-{{data:tobin zone}}" id="tobin">\n<h3>Tobinov Q</h3>\n<p class="value">{{data:tobin}}</p>\n<p>{{data:tobin badge}} prejšnji teden {{data:tobin prev}}</p>\n<p>{{data:tobin note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Kazalnik primerja, koliko so delnice ameriških nefinančnih podjetij vredne na borzi, s tem, koliko je vredno njihovo premoženje po odštetju dolgov in drugih obveznosti. Podatki temeljijo na ocenah ameriške centralne banke.</p><p><strong>Razvrstitev:</strong> Rdeče: 1,4 ali več. Rumeno: od 1,0 do manj kot 1,4. Zeleno: manj kot 1,0.</p></details>\n</article>\n<article class="indicator is-{{data:yieldCurve zone}}" id="yieldCurve">\n<h3>Razlika med donosnostjo 10-letnih in 2-letnih obveznic</h3>\n<p class="value">{{data:yieldCurve}}</p>\n<p>{{data:yieldCurve badge}} prejšnji teden {{data:yieldCurve prev}}</p>\n<p>{{data:yieldCurve note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Kazalnik primerja donosnost 10-letnih in 2-letnih ameriških državnih obveznic. Negativna vrednost pomeni, da imajo kratkoročnejše obveznice višjo donosnost od dolgoročnejših. Temu pravimo obrnjena krivulja donosnosti. Takšno stanje lahko opozarja na gospodarsko ohlajanje, vendar samo po sebi ne pove, ali in kdaj bo nastopila recesija.</p><p><strong>Razvrstitev:</strong> Rdeče: negativna razlika. Rumeno: razlika od 0 do manj kot 0,5 % ali največ 24 mesecev po zadnjem dnevu z negativno razliko. Zeleno: v drugih primerih.</p></details>\n</article>\n<article class="indicator is-{{data:sp500M2 zone}}" id="sp500M2">\n<h3>S&amp;P 500 glede na denarno maso M2</h3>\n<p class="value">{{data:sp500M2}}</p>\n<p>{{data:sp500M2 badge}} prejšnji teden {{data:sp500M2 prev}}</p>\n<p>{{data:sp500M2 note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Kazalnik primerja vrednost indeksa S&amp;P 500 s količino denarja v ameriškem gospodarstvu, merjeno z denarno maso M2. Ta vključuje gotovino ter denar na tekočih, varčevalnih in nekaterih drugih računih. Višje razmerje pomeni, da je vrednost indeksa visoka glede na količino denarja.</p><p><strong>Razvrstitev:</strong> Rdeče: med najvišjimi 10 % vrednosti v obdobju. Rumeno: med najvišjimi 30 %, a ne med najvišjimi 10 %. Zeleno: zunaj najvišjih 30 %.</p></details>\n</article>\n<article class="indicator is-{{data:vix zone}}" id="vix">\n<h3>VIX: pričakovana nihajnost</h3>\n<p class="value">{{data:vix}}</p>\n<p>{{data:vix badge}} prejšnji teden {{data:vix prev}}</p>\n<p>{{data:vix note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Kazalnik VIX kaže, kako močno bi lahko po pričakovanjih trga nihal indeks S&amp;P 500 v naslednjih 30 dneh. Izračunan je iz cen opcij. Nižja vrednost pomeni pričakovanje mirnejšega gibanja cen, višja pa večjih nihanj.</p><p><strong>Razvrstitev:</strong> Rdeče: manj kot 13. Rumeno: od 13 do manj kot 20. Zeleno: 20 ali več.</p></details>\n</article>\n<article class="indicator is-{{data:highYield zone}}" id="highYield">\n<h3>Razmik donosnosti visokodonosnih obveznic</h3>\n<p class="value">{{data:highYield}}</p>\n<p>{{data:highYield badge}} prejšnji teden {{data:highYield prev}}</p>\n<p>{{data:highYield note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Dodatna donosnost podjetniških obveznic nižje bonitete v primerjavi z državnimi obveznicami. Ožji razmik pomeni manjše nadomestilo za prevzem kreditnega tveganja, širši pa večje. Razvrstitev zelo ozek razmik obravnava kot opozorilo; širši razmik je v zelenem območju, čeprav kaže na večje zaznano kreditno tveganje.</p><p><strong>Razvrstitev:</strong> Rdeče: manj kot 3,0 %. Rumeno: od 3,0 % do manj kot 4,5 %. Zeleno: 4,5 % ali več.</p></details>\n</article>\n</div>\n<h3>Temperatura trga: Ameriške delnice</h3>\n<div class="split">\n<ul class="gauges">\n<li><span class="gauge is-{{data:temp-us zone}}" style="--value: {{data:temp-us number}}"><strong>{{data:temp-us number}}</strong></span><span class="gauge-label">{{data:temp-us note}}</span><small>prejšnji teden {{data:temp-us prev}} · datum pregleda {{data:reviewed semafor short}}</small></li>\n</ul>\n<figure class="chart" data-type="line" data-format="number" data-decimals="0" data-height="260" data-xformat="d. M. yyyy">\n<figcaption><strong>Temperatura trga v zadnjih dveh letih</strong> Tedensko, lestvica od 0 do 100 · {{data:range temp-us 2y}}.</figcaption>\n{{data:table temp-us 2y}}\n</figure>\n</div>\n</section>\n\n<section id="trg-kripto">\n<p class="eyebrow">Kriptotrg</p>\n<h2>Osem kazalnikov za kriptotrg</h2>\n<div class="indicator-grid">\n<article class="indicator is-{{data:nupl zone}}" id="nupl">\n<h3>NUPL bitcoina</h3>\n<p class="value">{{data:nupl}}</p>\n<p>{{data:nupl badge}} prejšnji teden {{data:nupl prev}}</p>\n<p>{{data:nupl note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Neto nerealizirani dobiček ali izguba imetnikov bitcoina, izražena kot delež tržne kapitalizacije. Vrednost 0,11 pomeni, da neto nerealizirani dobiček po tej metodologiji znaša 11 % tržne kapitalizacije. Vrhovi preteklih ciklov: 0,83 (2013), 0,79 (2017), 0,75 (2021) in 0,64 (2024).</p><p><strong>Razvrstitev:</strong> Rdeče: 0,60 ali več. Rumeno: od 0,45 do manj kot 0,60. Zeleno: manj kot 0,45.</p></details>\n</article>\n<article class="indicator is-{{data:mayer zone}}" id="mayer">\n<h3>Mayerjev multiplikator</h3>\n<p class="value">{{data:mayer}}</p>\n<p>{{data:mayer badge}} prejšnji teden {{data:mayer prev}}</p>\n<p>{{data:mayer note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Razmerje med ceno bitcoina in njenim 200-dnevnim povprečjem. Vrednost 0,83 pomeni, da je cena približno 17,0 % pod tem povprečjem. Višje vrednosti pomenijo večji odmik nad povprečje, vrednosti pod 1 pa ceno pod njim.</p><p><strong>Razvrstitev:</strong> Rdeče: 1,8 × ali več. Rumeno: od 1,3 × do manj kot 1,8 ×. Zeleno: manj kot 1,3 ×.</p></details>\n</article>\n<article class="indicator is-{{data:coinbasePremium zone}}" id="coinbasePremium">\n<h3>Premija na borzi Coinbase</h3>\n<p class="value">{{data:coinbasePremium}}</p>\n<p>{{data:coinbasePremium badge}} prejšnji teden {{data:coinbasePremium prev}}</p>\n<p>{{data:coinbasePremium note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Odstotna razlika med ceno bitcoina na borzi Coinbase v USD in na borzi Binance v USDT. Pozitivna vrednost pomeni višjo ceno na Coinbase, negativna pa nižjo. Razlika lahko pomaga pri spremljanju razmer med borzama, sama pa ne razkriva, kdo kupuje ali prodaja.</p><p><strong>Razvrstitev:</strong> Rdeče: +0,15 % ali več. Rumeno: od +0,05 % do manj kot +0,15 %. Zeleno: manj kot +0,05 %.</p></details>\n</article>\n<article class="indicator is-{{data:fearGreed zone}}" id="fearGreed">\n<h3>Indeks strahu in pohlepa</h3>\n<p class="value">{{data:fearGreed}}</p>\n<p>{{data:fearGreed badge}} prejšnji teden {{data:fearGreed prev}}</p>\n<p>{{data:fearGreed note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Sestavljeni kazalnik razpoloženja na kriptotrgu. Združuje več dejavnikov, med drugim nihajnost, obseg trgovanja in spletno zanimanje. Vrednost 0 označuje skrajni strah, vrednost 100 pa skrajni pohlep.</p><p><strong>Razvrstitev:</strong> Rdeče: 75 ali več. Rumeno: od 55 do manj kot 75. Zeleno: manj kot 55.</p></details>\n</article>\n<article class="indicator is-{{data:fundingRate zone}}" id="fundingRate">\n<h3>Stopnja financiranja terminskih pogodb</h3>\n<p class="value">{{data:fundingRate}}</p>\n<p>{{data:fundingRate badge}} prejšnji teden {{data:fundingRate prev}}</p>\n<p>{{data:fundingRate note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Pri trajnih terminskih pogodbah na bitcoin si imetniki pozicij na rast in na padec vsakih osem ur izmenjajo plačilo. Pozitivna stopnja pomeni, da plačujejo tisti, ki stavijo na rast, pogosto z izposojenim denarjem. Višja stopnja pomeni večje povpraševanje po takšnih pozicijah. Ob padcu cene se lahko te pozicije hitro zaprejo. Prikazana vrednost je stopnja borze Binance, preračunana na letno raven.</p><p><strong>Razvrstitev:</strong> Rdeče: +20 % ali več. Rumeno: od +10 % do manj kot +20 %. Zeleno: manj kot +10 %.</p></details>\n</article>\n<article class="indicator is-{{data:etfFlows zone}}" id="etfFlows">\n<h3>Tokovi v ameriške ETF-je na bitcoin</h3>\n<p class="value">{{data:etfFlows}}</p>\n<p>{{data:etfFlows badge}} prejšnji teden {{data:etfFlows prev}}</p>\n<p>{{data:etfFlows note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Prilivi v vse ameriške borzne sklade (ETF), ki neposredno držijo bitcoin, zmanjšani za odlive. Pozitivna vrednost pomeni, da so vlagatelji v zadnjih 30 dneh v sklade vložili več denarja, kot so ga dvignili. Skladi so začeli poslovati januarja 2024, zato je obdobje za primerjavo s preteklostjo kratko.</p><p><strong>Razvrstitev:</strong> Rdeče: +6 mrd USD ali več. Rumeno: od +3 mrd USD do manj kot +6 mrd USD. Zeleno: manj kot +3 mrd USD.</p></details>\n</article>\n<article class="indicator is-{{data:ssr zone}}" id="ssr">\n<h3>Razmerje med bitcoinom in stabilnimi kovanci</h3>\n<p class="value">{{data:ssr}}</p>\n<p>{{data:ssr badge}} prejšnji teden {{data:ssr prev}}</p>\n<p>{{data:ssr note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Tržna kapitalizacija bitcoina, deljena s skupno vrednostjo stabilnih kovancev, vezanih na ameriški dolar, ki znaša 281 milijard USD. Stabilni kovanci so kriptožetoni, katerih vrednost sledi dolarju; vlagatelji z njimi pogosto kupujejo kriptovalute. Višje razmerje pomeni, da je takšnih sredstev manj glede na velikost bitcoina. Ker je količina stabilnih kovancev do leta 2022 hitro rasla, primerjamo samo zadnja štiri leta.</p><p><strong>Razvrstitev:</strong> Rdeče: med najvišjimi 10 % vrednosti v obdobju. Rumeno: med najvišjimi 30 %, a ne med najvišjimi 10 %. Zeleno: zunaj najvišjih 30 %.</p></details>\n</article>\n<article class="indicator is-{{data:mvrvZ zone}}" id="mvrvZ">\n<h3>Z-vrednost MVRV za bitcoin</h3>\n<p class="value">{{data:mvrvZ}}</p>\n<p>{{data:mvrvZ badge}} prejšnji teden {{data:mvrvZ prev}}</p>\n<p>{{data:mvrvZ note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Razlika med tržno in realizirano kapitalizacijo bitcoina, deljena s standardnim odklonom tržne kapitalizacije. Realizirana kapitalizacija vrednoti kovance po ceni ob njihovem zadnjem premiku. Tako ponuja približek nabavne vrednosti imetnikov, ki ni nujno enaka njihovi dejanski nakupni ceni.</p><p><strong>Razvrstitev:</strong> Rdeče: 3 ali več. Rumeno: od 2 do manj kot 3. Zeleno: manj kot 2.</p></details>\n</article>\n</div>\n<h3>Temperatura trga: Kriptotrg</h3>\n<div class="split">\n<ul class="gauges">\n<li><span class="gauge is-{{data:temp-crypto zone}}" style="--value: {{data:temp-crypto number}}"><strong>{{data:temp-crypto number}}</strong></span><span class="gauge-label">{{data:temp-crypto note}}</span><small>prejšnji teden {{data:temp-crypto prev}} · datum pregleda {{data:reviewed semafor short}}</small></li>\n</ul>\n<figure class="chart" data-type="line" data-format="number" data-decimals="0" data-height="260" data-xformat="d. M. yyyy">\n<figcaption><strong>Temperatura trga v zadnjih dveh letih</strong> Tedensko, lestvica od 0 do 100 · {{data:range temp-crypto 2y}}.</figcaption>\n{{data:table temp-crypto 2y}}\n</figure>\n</div>\n</section>\n\n<section id="trg-zlato">\n<p class="eyebrow">Zlato</p>\n<h2>Štirje kazalniki za zlato</h2>\n<div class="indicator-grid">\n<article class="indicator is-{{data:goldReal zone}}" id="goldReal">\n<h3>Cena zlata, prilagojena inflaciji</h3>\n<p class="value">{{data:goldReal}}</p>\n<p>{{data:goldReal badge}} prejšnji teden {{data:goldReal prev}}</p>\n<p>{{data:goldReal note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Da bi lahko današnjo ceno zlata primerjali s preteklimi, smo vse cene preračunali na kupno moč dolarja v oktobru 2026. Pri tem smo uporabili ameriški indeks cen življenjskih potrebščin (CPI), ki meri inflacijo. Po tem preračunu bi takratna vrhova cene za eno trojsko unčo zlata znašala 3.678 USD januarja 1980 in 2.822 USD septembra 2011.</p><p><strong>Razvrstitev:</strong> Rdeče: med najvišjimi 10 % vrednosti v obdobju. Rumeno: med najvišjimi 30 %, a ne med najvišjimi 10 %. Zeleno: zunaj najvišjih 30 %.</p></details>\n</article>\n<article class="indicator is-{{data:goldM2 zone}}" id="goldM2">\n<h3>Zlato glede na denarno maso M2</h3>\n<p class="value">{{data:goldM2}}</p>\n<p>{{data:goldM2 badge}} prejšnji teden {{data:goldM2 prev}}</p>\n<p>{{data:goldM2 note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Cena trojske unče zlata v USD, deljena z ameriško denarno maso M2, izraženo v milijardah USD. Razmerje prikazuje gibanje cene zlata glede na količino denarja. Januarja 1980 je doseglo 0,573.</p><p><strong>Razvrstitev:</strong> Rdeče: med najvišjimi 10 % vrednosti v obdobju. Rumeno: med najvišjimi 30 %, a ne med najvišjimi 10 %. Zeleno: zunaj najvišjih 30 %.</p></details>\n</article>\n<article class="indicator is-{{data:goldSilver zone}}" id="goldSilver">\n<h3>Razmerje med cenama zlata in srebra</h3>\n<p class="value">{{data:goldSilver}}</p>\n<p>{{data:goldSilver badge}} prejšnji teden {{data:goldSilver prev}}</p>\n<p>{{data:goldSilver note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Kazalnik pove, koliko unč srebra je vredna ena unča zlata. Pri razmerju 83,5 je ena unča zlata vredna toliko kot 83,5 unče srebra. Višje razmerje pomeni, da je zlato dražje v primerjavi s srebrom, nižje pa obratno. Marca 2020 je razmerje doseglo 123. Ena unča zlata je bila takrat vredna toliko kot 123 unč srebra.</p><p><strong>Razvrstitev:</strong> Rdeče: 85 ali več. Rumeno: od 70 do manj kot 85. Zeleno: manj kot 70.</p></details>\n</article>\n<article class="indicator is-{{data:goldTrend zone}}" id="goldTrend">\n<h3>Odmik cene zlata od 200-dnevnega povprečja</h3>\n<p class="value">{{data:goldTrend}}</p>\n<p>{{data:goldTrend badge}} prejšnji teden {{data:goldTrend prev}}</p>\n<p>{{data:goldTrend note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Odstotni odmik cene zlata od povprečja zadnjih 200 trgovalnih dni. Pozitivna vrednost pomeni ceno nad povprečjem, negativna pa pod njim. Trenutno prikazana vrednost pomeni, da je cena 16,4 % pod povprečjem.</p><p><strong>Razvrstitev:</strong> Rdeče: +15 % ali več. Rumeno: od +5 % do manj kot +15 %. Zeleno: manj kot +5 %.</p></details>\n</article>\n</div>\n<h3>Temperatura trga: Zlato</h3>\n<div class="split">\n<ul class="gauges">\n<li><span class="gauge is-{{data:temp-gold zone}}" style="--value: {{data:temp-gold number}}"><strong>{{data:temp-gold number}}</strong></span><span class="gauge-label">{{data:temp-gold note}}</span><small>prejšnji teden {{data:temp-gold prev}} · datum pregleda {{data:reviewed semafor short}}</small></li>\n</ul>\n<figure class="chart" data-type="line" data-format="number" data-decimals="0" data-height="260" data-xformat="d. M. yyyy">\n<figcaption><strong>Temperatura trga v zadnjih dveh letih</strong> Tedensko, lestvica od 0 do 100 · {{data:range temp-gold 2y}}.</figcaption>\n{{data:table temp-gold 2y}}\n</figure>\n</div>\n</section>\n\n<section id="trg-slovenija">\n<p class="eyebrow">Slovenske delnice</p>\n<h2>Štirje kazalniki za slovenski delniški trg</h2>\n<div class="indicator-grid">\n<article class="indicator is-{{data:sbitopM2 zone}}" id="sbitopM2">\n<h3>SBITOP glede na denarno maso M2 evrskega območja</h3>\n<p class="value">{{data:sbitopM2}}</p>\n<p>{{data:sbitopM2 badge}} prejšnji teden {{data:sbitopM2 prev}}</p>\n<p>{{data:sbitopM2 note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Vrednost indeksa SBITOP, deljena z denarno maso M2 evrskega območja, izraženo v bilijonih EUR. Razmerje omogoča spremljanje gibanja indeksa glede na denarno maso. Zadnja vrednost indeksa je 2.916 točk.</p><p><strong>Razvrstitev:</strong> Rdeče: med najvišjimi 10 % vrednosti v obdobju. Rumeno: med najvišjimi 30 %, a ne med najvišjimi 10 %. Zeleno: zunaj najvišjih 30 %.</p></details>\n</article>\n<article class="indicator is-{{data:sbitopGdp zone}}" id="sbitopGdp">\n<h3>SBITOP glede na BDP Slovenije</h3>\n<p class="value">{{data:sbitopGdp}}</p>\n<p>{{data:sbitopGdp badge}} prejšnji teden {{data:sbitopGdp prev}}</p>\n<p>{{data:sbitopGdp note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Vrednost indeksa SBITOP, deljena z BDP Slovenije v zadnjih štirih četrtletjih, izraženim v milijardah EUR. Upoštevani BDP znaša 75,1 milijarde EUR. Razmerje spremlja indeks glede na velikost gospodarstva; ne prikazuje deleža borzne kapitalizacije v BDP.</p><p><strong>Razvrstitev:</strong> Rdeče: med najvišjimi 10 % vrednosti v obdobju. Rumeno: med najvišjimi 30 %, a ne med najvišjimi 10 %. Zeleno: zunaj najvišjih 30 %.</p></details>\n</article>\n<article class="indicator is-{{data:sbitopTrend zone}}" id="sbitopTrend">\n<h3>Odmik indeksa SBITOP od 200-dnevnega povprečja</h3>\n<p class="value">{{data:sbitopTrend}}</p>\n<p>{{data:sbitopTrend badge}} prejšnji teden {{data:sbitopTrend prev}}</p>\n<p>{{data:sbitopTrend note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Odstotni odmik indeksa SBITOP od povprečja zadnjih 200 trgovalnih dni. Pozitivna vrednost pomeni indeks nad povprečjem, negativna pa pod njim. Trenutno prikazana vrednost pomeni, da je indeks 3,8 % pod povprečjem.</p><p><strong>Razvrstitev:</strong> Rdeče: +15 % ali več. Rumeno: od +5 % do manj kot +15 %. Zeleno: manj kot +5 %.</p></details>\n</article>\n<article class="indicator is-{{data:siSpread zone}}" id="siSpread">\n<h3>Razmik donosnosti slovenskih in nemških 10-letnih obveznic</h3>\n<p class="value">{{data:siSpread}}</p>\n<p>{{data:siSpread badge}} prejšnji teden {{data:siSpread prev}}</p>\n<p>{{data:siSpread note}}</p>\n<details><summary>Kaj to pomeni?</summary><p>Razlika med donosnostjo 10-letnih obveznic Republike Slovenije in Nemčije. Večji razmik pomeni, da vlagatelji za posojanje Sloveniji zahtevajo višje nadomestilo, ker zaznavajo večje tveganje. Najvišji je bil v avgustu 2012 med dolžniško krizo evrskega območja, ko je znašal 5,47 %. Razvrstitev zelo ozek razmik obravnava kot opozorilo, podobno kot pri razmiku visokodonosnih obveznic: vlagatelji tedaj tveganja skoraj ne zaznavajo. Primerjamo mesece od uvedbe evra januarja 2007.</p><p><strong>Razvrstitev:</strong> Rdeče: med najnižjimi 10 % vrednosti od uvedbe evra. Rumeno: med najnižjimi 30 %, a ne med najnižjimi 10 %. Zeleno: zunaj najnižjih 30 %.</p></details>\n</article>\n</div>\n<h3>Temperatura trga: Slovenske delnice</h3>\n<div class="split">\n<ul class="gauges">\n<li><span class="gauge is-{{data:temp-si zone}}" style="--value: {{data:temp-si number}}"><strong>{{data:temp-si number}}</strong></span><span class="gauge-label">{{data:temp-si note}}</span><small>prejšnji teden {{data:temp-si prev}} · datum pregleda {{data:reviewed semafor short}}</small></li>\n</ul>\n<figure class="chart" data-type="line" data-format="number" data-decimals="0" data-height="260" data-xformat="d. M. yyyy">\n<figcaption><strong>Temperatura trga v zadnjih dveh letih</strong> Tedensko, lestvica od 0 do 100 · {{data:range temp-si 2y}}.</figcaption>\n{{data:table temp-si 2y}}\n</figure>\n</div>\n</section>\n\n<section>\n<p class="eyebrow">Viri</p>\n<h2>Od kod so podatki</h2>\n<h3>Ameriške delnice</h3>\n<ul>\n<li>{{data:cape source}}</li>\n<li>{{data:buffett source}}</li>\n<li>{{data:tobin source}}</li>\n<li>{{data:yieldCurve source}}</li>\n<li>{{data:sp500M2 source}}</li>\n<li>{{data:vix source}}</li>\n<li>{{data:highYield source}}</li>\n</ul>\n<h3>Kriptotrg</h3>\n<ul>\n<li>{{data:nupl source}}</li>\n<li>{{data:mayer source}}</li>\n<li>{{data:coinbasePremium source}}</li>\n<li>{{data:fearGreed source}}</li>\n<li>{{data:fundingRate source}}</li>\n<li>{{data:etfFlows source}}</li>\n<li>{{data:ssr source}}</li>\n<li>{{data:mvrvZ source}}</li>\n</ul>\n<h3>Zlato</h3>\n<ul>\n<li>{{data:goldReal source}}</li>\n<li>{{data:goldM2 source}}</li>\n<li>{{data:goldSilver source}}</li>\n<li>{{data:goldTrend source}}</li>\n</ul>\n<h3>Slovenske delnice</h3>\n<ul>\n<li>{{data:sbitopM2 source}}</li>\n<li>{{data:sbitopGdp source}}</li>\n<li>{{data:sbitopTrend source}}</li>\n<li>{{data:siSpread source}}</li>\n</ul>\n<p>Podatki se objavljajo različno pogosto, zato je ob vsakem naveden datum ali obdobje, na katero se nanaša.</p>\n</section>\n\n<section>\n<p class="eyebrow">Razlaga</p>\n<h2>Kako razumeti barve in ocene</h2>\n<p>Barva prikazuje, v katero območje se kazalnik uvršča po merilih na kartici. Rdeče območje opozarja na razmere, ki jih izbrani pristop obravnava kot manj ugodne, ne določa pa, ali in kdaj se bodo cene obrnile. Zeleno območje prav tako ne pomeni varne naložbe ali rasti cene.</p>\n<p>Meje med barvami smo določili sami in jih navajamo pri vsakem kazalniku. Posamezni kazalniki merijo različne vidike trga, zato jih je smiselno brati skupaj z razlagami. Temperatura trga njihov položaj povzema, ne nadomešča pa posameznih podatkov.</p>\n<p>Podatki izvirajo iz javno dostopnih virov in se nanašajo na različne datume. Nekateri se objavljajo dnevno, drugi mesečno ali četrtletno. Datum pregleda zato ni nujno tudi datum posameznega podatka.</p>\n<h3 id="izracun">Kako izračunamo temperaturo trga</h3>\n<p>Temperatura trga povzema zgodovinski položaj kazalnikov posameznega trga. Vsak kazalnik razvrstimo med njegove pretekle vrednosti v obdobju razpoložljivih podatkov, pri kazalnikih z navedbo »zadnjih desetih let« pa v zadnjih desetih letih, in izračunamo, od kolikšnega deleža teh vrednosti je današnja višja (od 0 do 100 %). Temperatura je navadno povprečje teh deležev in povzetek izbranih podatkov, ne napoved prihodnjih cen. Kjer več kazalnikov meri podobno (Buffettov kazalnik in Tobinov Q; NUPL, Z-vrednost MVRV in razmerje med bitcoinom in stabilnimi kovanci; SBITOP glede na M2 in BDP), v povprečju skupaj štejejo kot en kazalnik.</p>\n<ul>\n<li>Ameriške delnice: Povprečje sedmih kazalnikov. Buffettov kazalnik in Tobinov Q merita podobno in skupaj štejeta kot en kazalnik. Pri VIX, razmiku donosnosti visokodonosnih obveznic in razliki donosnosti državnih obveznic lestvico obrnemo, ker razvrstitev tam nizke vrednosti obravnava kot opozorilo.</li>\n<li>Kriptotrg: Povprečje osmih kazalnikov. NUPL bitcoina, Z-vrednost MVRV za bitcoin in Razmerje med bitcoinom in stabilnimi kovanci merijo podobno in skupaj štejejo kot en kazalnik. Temperatura kriptotrga ni enaka indeksu strahu in pohlepa, ki je eden od osmih kazalnikov v njej.</li>\n<li>Zlato: Povprečje štirih kazalnikov. Združuje primerjave z inflacijo, denarno maso, srebrom in 200-dnevnim povprečjem.</li>\n<li>Slovenske delnice: Povprečje štirih kazalnikov. SBITOP glede na denarno maso M2 evrskega območja in SBITOP glede na BDP Slovenije merita podobno in skupaj štejeta kot en kazalnik. Združuje primerjave z denarno maso, BDP in 200-dnevnim povprečjem ter razmik do nemških obveznic. Pri razmiku lestvico obrnemo, ker razvrstitev nizke vrednosti obravnava kot opozorilo.</li>\n</ul>\n<p>Graf zgodovine: Od 14. septembra 2026 graf kaže temperaturo, kot je bila objavljena na tej strani. Starejše vrednosti so ocenjene z današnjimi merili: vsak teden razvrstimo med iste zgodovinske podatke kot današnjo vrednost, zato kaže, kako visoko so bili trgi glede na današnjo lestvico, ne tega, kar bi semafor takrat prikazal.</p>\n<p class="investment-warning"><strong>Opozorilo o tveganjih:</strong> Naložbe v delnice, kriptosredstva, zlato in druge naložbene razrede so povezane s tveganjem, tudi z možnostjo izgube dela ali celotnega vloženega zneska. Cene lahko močno nihajo in se hitro spremenijo, na vrednost naložbe pa vplivajo tudi valutna razmerja, davki in stroški. Pregled na tej strani je informativen in ni naložbeno priporočilo ali nasvet za nakup oziroma prodajo. Pretekli podatki ne zagotavljajo prihodnjih rezultatov; pred odločitvijo upoštevajte svoje cilje, naložbeno obdobje in zmožnost prevzemanja tveganja, po potrebi pa se posvetujte z našo ekipo.</p>\n</section>\n\n<section class="cta-banner">\n<p class="eyebrow">Brezplačen posvet</p>\n<h2>Kaj stanje trga pomeni za vaš portfelj?</h2>\n<p>Rezervirajte brezplačen posvet z našo ekipo za upravljanje naložb.</p>\n<p class="cta-actions"><a class="btn btn-outline" href="tel:+38641344973">041 344 973</a> <a class="btn btn-primary" href="/posvet">Rezervirajte brezplačen posvet</a></p>\n</section>\n' WHERE path = '/semafor' AND MD5(body) = 'd5254a84fc8e1a9a2e963c52460653ac';
