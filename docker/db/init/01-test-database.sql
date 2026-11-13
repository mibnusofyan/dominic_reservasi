-- Database terpisah untuk tes otomatis, agar tes tidak menyentuh data pengembangan.
CREATE DATABASE IF NOT EXISTS dominic_reservasi_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON dominic_reservasi_test.* TO 'dominic'@'%';
