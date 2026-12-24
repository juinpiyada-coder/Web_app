-- Migration for KC Ahitan / Sarkaghat Vikas
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS father_name VARCHAR(150) NULL AFTER full_name,
  ADD COLUMN IF NOT EXISTS ward_number VARCHAR(50) NULL AFTER village_id;

CREATE TABLE IF NOT EXISTS campaign_slogans (
  slogan_id INT AUTO_INCREMENT PRIMARY KEY,
  text_en VARCHAR(255) NOT NULL,
  text_hi VARCHAR(255) NULL,
  display_order INT NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO campaign_slogans (text_en, display_order, is_active) VALUES
('My Village, My Development.', 1, 1),
('My Sarkaghat, My Development.', 2, 1),
('Our Region, Our Future.', 3, 1),
('Our Sarkaghat, Our Responsibility.', 4, 1),
('Development of My Village, Development of Myself.', 5, 1),
('Our Identity, KC Ahitan.', 6, 1);
