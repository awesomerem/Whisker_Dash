-- OPTIONAL. The skin catalog (7 skins). The game needs at least the default skin "ginger" to exist,
-- so import this unless you add your own skins from Admin -> Skin catalog.
INSERT IGNORE INTO `skins` (`slug`, `name`, `price_coins`, `body`, `dark`, `cream`, `accessory`, `is_default`, `is_active`, `created_at`) VALUES
('ginger',   'Ginger',          0,   '#f0903c', '#c96a1c', '#fff3d6', 'none',   1, 1, UTC_TIMESTAMP()),
('midnight', 'Midnight',        40,  '#2b2d42', '#14151f', '#8d99ae', 'none',   0, 1, UTC_TIMESTAMP()),
('snowball', 'Snowball',        60,  '#f4f4f8', '#c4c8d8', '#ffffff', 'bow',    0, 1, UTC_TIMESTAMP()),
('calico',   'Calico Scarf',    80,  '#e9e0cf', '#8a5a2b', '#fffaf0', 'scarf',  0, 1, UTC_TIMESTAMP()),
('wizard',   'Wizard Whiskers', 150, '#6c63ff', '#3d36b3', '#ece9ff', 'hat',    0, 1, UTC_TIMESTAMP()),
('cyber',    'Cyber Cat',       120, '#2de2e6', '#9d4edd', '#e9ffff', 'shades', 0, 1, UTC_TIMESTAMP()),
('royal',    'Royal Tabby',     200, '#c9a227', '#7a5c00', '#fff4c2', 'crown',  0, 1, UTC_TIMESTAMP());
