<?php
/*
 * ============================================================
 *  KONFIGURASI SMART GYM ARB GYM (PHP native procedural)
 *  Ubah sesuai komputer server, lalu simpan.
 * ============================================================
 */

// ---- Database MySQL/MariaDB XAMPP
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'smart_gym');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---- Token perangkat (min. 16 karakter). SAMA dengan config.h (ESP32) dan config.json (deteksi).
// Buat token baru dengan:  php -r "echo bin2hex(random_bytes(16));"
define('DEVICE_TOKEN', 'ganti-dengan-token-acak-32-karakter');

// ---- Jam operasional ARB GYM, untuk menghitung T_op (tingkat penggunaan alat)
define('JAM_BUKA', '07:00');
define('JAM_TUTUP', '21:00');

// ---- Zona waktu (WITA)
define('ZONA_WAKTU', 'Asia/Makassar');

// ---- MQTT (Mosquitto). Boleh belum dipasang: ESP32 tetap memakai respons HTTP.
define('MQTT_AKTIF', true);
define('MQTT_HOST', '127.0.0.1');
define('MQTT_PORT', 1883);
define('MQTT_USER', 'web');
define('MQTT_PASS', 'ganti-password-mqtt');

// ---- Pengaturan lain
define('DASHBOARD_REFRESH_DETIK', 10);   // dashboard memuat ulang data tiap 10 detik
define('HEARTBEAT_TIMEOUT_DETIK', 180);  // perangkat dianggap Offline setelah 3 menit tanpa heartbeat
define('DEDUPE_DETIK', 5);               // kartu sama di unit sama < 5 detik tidak dicatat ulang
define('TAMPILKAN_ERROR', true);         // ubah ke false setelah sistem stabil

date_default_timezone_set(ZONA_WAKTU);
