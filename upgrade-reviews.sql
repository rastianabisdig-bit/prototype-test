USE martabak_hihu;

-- Jalankan sekali bila database martabak_hihu sudah dibuat sebelum fitur Selesai/Ulasan.
ALTER TABLE orders
  MODIFY status ENUM('diterima','diproses','diantarkan','selesai') NOT NULL DEFAULT 'diterima';

CREATE TABLE IF NOT EXISTS reviews (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id VARCHAR(24) NOT NULL UNIQUE,
  display_name VARCHAR(80) NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT reviews_order_fk FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  INDEX reviews_created_at_idx (created_at)
) ENGINE=InnoDB;
