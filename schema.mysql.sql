-- schema.sql
-- Database schema for My PHP App
-- Created on: 2025-07-18
-- PHP 8.2.26 / MySQL 8.0.40


-- Example: users table
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sessions table
CREATE TABLE IF NOT EXISTS sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    session_token VARCHAR(64) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Companies table
CREATE TABLE IF NOT EXISTS companies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(255) NOT NULL,
    company_number VARCHAR(100) NOT NULL UNIQUE,

    address_line1 VARCHAR(255) NOT NULL,
    address_line2 VARCHAR(255) DEFAULT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) DEFAULT NULL,
    postal_code VARCHAR(20) NOT NULL,
    country VARCHAR(100) NOT NULL,

    contact_name VARCHAR(100) NOT NULL,
    contact_phone VARCHAR(50) DEFAULT NULL,
    contact_email VARCHAR(100) DEFAULT NULL,

    notes TEXT DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Clients table
CREATE TABLE IF NOT EXISTS clients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE users
ADD COLUMN password_reset_token VARCHAR(64) DEFAULT NULL,
ADD COLUMN password_reset_expires DATETIME DEFAULT NULL;

ALTER TABLE users
ADD COLUMN is_verified TINYINT(1) DEFAULT 0,
ADD COLUMN verification_token VARCHAR(64) DEFAULT NULL;

ALTER TABLE users ADD COLUMN role VARCHAR(50) DEFAULT 'client';
ALTER TABLE users ADD COLUMN full_name VARCHAR(255) AFTER username;
ALTER TABLE users ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE users ADD COLUMN primary_phone VARCHAR(50) NULL AFTER email;
ALTER TABLE users ADD COLUMN notes TEXT DEFAULT NULL;

ALTER TABLE companies ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE companies ADD UNIQUE (company_name);
ALTER TABLE companies ADD UNIQUE (company_number);

CREATE INDEX idx_sessions_user_id ON sessions(user_id);
CREATE INDEX idx_companies_enabled ON companies(enabled);
CREATE INDEX idx_clients_user_id ON clients(user_id);
CREATE INDEX idx_clients_company_id ON clients(company_id);
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_enabled ON users(enabled);

ALTER TABLE clients ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1;

-- Recipients table
CREATE TABLE IF NOT EXISTS recipients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    recipient_name VARCHAR(255) NOT NULL,
    address_line1 VARCHAR(255) DEFAULT NULL,
    address_line2 VARCHAR(255) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    state VARCHAR(100) DEFAULT NULL,
    postal_code VARCHAR(20) DEFAULT NULL,
    country VARCHAR(100) DEFAULT NULL,
    contact_name VARCHAR(100) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    recipient_type ENUM('individual', 'station', 'other') NOT NULL,
    notes TEXT DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE recipients
ADD UNIQUE KEY unique_company_recipient (company_id, recipient_name);

ALTER TABLE companies
ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE users
ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE clients
ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE users
ADD COLUMN skin VARCHAR(20) DEFAULT 'vapor';

-- Orders table
CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_type ENUM('audio_video', 'static_motion', 'other') NOT NULL,
  revision_of_order_id INT UNSIGNED NULL,
  company_id INT UNSIGNED NOT NULL,
  client_id INT UNSIGNED NOT NULL,
  account_rep_id INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add indexes for foreign key lookups
CREATE INDEX idx_orders_company_id ON orders(company_id);
CREATE INDEX idx_orders_client_id ON orders(client_id);
CREATE INDEX idx_orders_account_rep_id ON orders(account_rep_id);

-- AV Orders table
CREATE TABLE orders_audio_video (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,

  -- Promoter Information
  promoter_name VARCHAR(255),
  promoter_company VARCHAR(255),
  promoter_email VARCHAR(255),
  promoter_phone VARCHAR(50),

  -- AV Order Details
  purchase_order VARCHAR(100),
  audio_order TINYINT DEFAULT 0,
  audio_order_rush TINYINT DEFAULT 0,
  audio_deadline_date DATE NULL,
  audio_require_approval TINYINT DEFAULT 0,
  video_order TINYINT DEFAULT 0,
  video_order_rush TINYINT DEFAULT 0,
  video_deadline_date DATE NULL,
  video_require_approval TINYINT DEFAULT 0,

  -- AV Event Info
  headliner TEXT NOT NULL,
  support TEXT,
  venue VARCHAR(255) NOT NULL,
  venue_mention_the TINYINT DEFAULT 0,
  market VARCHAR(255) NOT NULL,
  event_dates TEXT NOT NULL,
  event_times TEXT,
  custom_string_dates TEXT NOT NULL,

  -- AV Local Copy
  intro_line TEXT,
  outro_line TEXT,
  produced_by TEXT,
  audio_ids TEXT,
  video_ids TEXT,
  required_logos VARCHAR(255),

  -- AV Ticket Info
  on_sale_day_time VARCHAR(255),
  mention_reserve_seats ENUM('yes', 'no') DEFAULT 'no',
  ticket_info_locations TEXT,

  -- AV Spot Information
  custom_isci VARCHAR(20),

  -- AV Shipping
  special_instructions TEXT,

  -- AV Delivery Options
  comcast_delivery TINYINT DEFAULT 0,
  comcast_hd_delivery TINYINT DEFAULT 0,
  comcast_hd_station VARCHAR(255),
  comcast_hd_standard_overnight TINYINT DEFAULT 0,
  comcast_hd_one_hour TINYINT DEFAULT 0,
  comcast_hd_closed_caption TINYINT DEFAULT 0,
  comcast_sd_delivery TINYINT DEFAULT 0,
  comcast_sd_station VARCHAR(255),
  comcast_sd_standard_overnight TINYINT DEFAULT 0,
  comcast_sd_one_hour TINYINT DEFAULT 0,
  comcast_sd_closed_caption TINYINT DEFAULT 0,

  broadcast_link TINYINT DEFAULT 0,
  broadcast_link_emails TEXT,
  broadcast_custom_file_spec TEXT,

  web_dub TINYINT DEFAULT 0,
  web_dub_emails TEXT,
  web_dub_custom_file_spec TEXT,

  venue_files TINYINT DEFAULT 0,
  venue_files_emails TEXT,
  venue_files_custom_file_spec TEXT,

  -- Audio/Video Spot Matrix
  audio_spots_json TEXT DEFAULT NULL,
  video_spots_json TEXT DEFAULT NULL,

  notes TEXT DEFAULT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE INDEX idx_orders_audio_video_order_id ON orders_audio_video(order_id);

-- Create static motion table
CREATE TABLE orders_static_motion (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,

  notes TEXT DEFAULT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE INDEX idx_orders_static_motion_order_id ON orders_static_motion(order_id);

-- Create other orders table
CREATE TABLE orders_other (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,

  notes TEXT DEFAULT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE INDEX idx_orders_other_order_id ON orders_other(order_id);




-- settings.sql

CREATE TABLE settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value VARCHAR(50) NOT NULL
);

-- Insert default values matching the form
INSERT INTO settings (setting_key, setting_value) VALUES
('invoice_cost_av_order', '0.00'),
('invoice_cost_sm_order', '0.00'),
('av_rush_audio_order', '125.00'),
('av_rush_video_order', '150.00'),
('sm_rush_order', '50.00'),
('sm_single_market_admat_set', '150.00'),
('sm_single_market_production_template_set', '150.00'),
('sm_single_market_localization_per_market', '50.00'),
('sm_single_market_add_venue_logo_per_market', '50.00');


-- Example: tours table
CREATE TABLE IF NOT EXISTS tours (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    headliner TEXT NOT NULL,
    support TEXT,
    intro_line TEXT,
    outro_line TEXT,
    notes TEXT DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


ALTER TABLE tours
ADD COLUMN produced_by TEXT DEFAULT NULL;

-- Example: feedback table
CREATE TABLE feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    user_name VARCHAR(255) DEFAULT NULL,
    message TEXT NOT NULL,
    page_url VARCHAR(512),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE companies MODIFY address_line1 VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE companies MODIFY city VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE companies MODIFY postal_code VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE companies MODIFY country VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE companies MODIFY contact_name VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE companies ADD UNIQUE(company_name);

ALTER TABLE clients ADD UNIQUE INDEX unique_user_id (user_id);

-- this is not ideal: TEXT fields only evaluate up to the first 255 characters in MYSQL
ALTER TABLE tours ADD UNIQUE KEY uniq_headliner_support (headliner(255), support(255));

-- Example: artists table
CREATE TABLE IF NOT EXISTS artists (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    artist_name VARCHAR(255) NOT NULL,
    notes TEXT DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


INSERT INTO artists (artist_name) VALUES
('Timecop1983'),
('Droid Bishop'),
('Hotel Pools'),
('The Midnight'),
('College'),
('MGMT'),
('Kavinsky')



-- 1) Add account_rep_id (nullable)
ALTER TABLE tours
  ADD COLUMN account_rep_id INT NULL AFTER notes;

-- 2) Remove old columns from tours
ALTER TABLE tours
  DROP COLUMN headliner,
  DROP COLUMN support;

-- 3) Create join table
CREATE TABLE IF NOT EXISTS tours_artists (
  tour_id   INT UNSIGNED NOT NULL,
  artist_id INT UNSIGNED NOT NULL,
  headliner TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (tour_id, artist_id),          -- unique tour+artist
  KEY idx_tours_artists_artist_id (artist_id) -- fk index (tour_id covered by PK)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE tours
  ADD COLUMN tour_name TEXT NULL AFTER id;


INSERT INTO tours (tour_name) VALUES
('Timecop1983 2025'),
('Droid Bishop 2025'),
('Hotel Pools 2025'),
('The Midnight 2025'),
('College 2025'),
('MGMT 2025'),
('Kavinsky 2025')

-- venues

CREATE TABLE IF NOT EXISTS venues (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    venue_name VARCHAR(50) NOT NULL UNIQUE,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    company_id INT UNSIGNED NOT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE venues MODIFY company_id INT NULL;
ALTER TABLE orders MODIFY account_rep_id INT NULL;

-- 1) Add nullable lookup columns
ALTER TABLE orders_audio_video
  ADD COLUMN tour_id  INT NULL,
  ADD COLUMN venue_id INT NULL;

-- Migration: Centralize enabled field to orders table
-- Add enabled column to orders table if it doesn't exist
ALTER TABLE orders
  ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1;

-- Remove enabled column from child tables after migration is verified
ALTER TABLE orders_audio_video DROP COLUMN enabled;
ALTER TABLE orders_static_motion DROP COLUMN enabled;

-- Add Static/Motion specific fields
ALTER TABLE orders_static_motion ADD COLUMN needed_by DATE NULL AFTER order_id;
ALTER TABLE orders_static_motion ADD COLUMN order_rush TINYINT DEFAULT 0 AFTER needed_by;
ALTER TABLE orders_static_motion ADD COLUMN delivery_email VARCHAR(255) DEFAULT NULL AFTER order_rush;
ALTER TABLE orders_static_motion ADD COLUMN delivery_email_alt VARCHAR(255) DEFAULT NULL AFTER delivery_email;
ALTER TABLE orders_static_motion ADD COLUMN po_number VARCHAR(100) DEFAULT NULL AFTER delivery_email_alt;
ALTER TABLE orders_static_motion ADD COLUMN additional_delivery_instructions TEXT DEFAULT NULL AFTER po_number;
ALTER TABLE orders_static_motion ADD COLUMN headliner TEXT DEFAULT NULL AFTER additional_delivery_instructions;
ALTER TABLE orders_static_motion ADD COLUMN support TEXT DEFAULT NULL AFTER headliner;
ALTER TABLE orders_static_motion ADD COLUMN markets_json TEXT DEFAULT NULL AFTER support;
ALTER TABLE orders_static_motion ADD COLUMN single_market_admat_set TINYINT DEFAULT 0 AFTER markets_json;
ALTER TABLE orders_static_motion ADD COLUMN single_market_production_template_set TINYINT DEFAULT 0 AFTER single_market_admat_set;
ALTER TABLE orders_static_motion ADD COLUMN single_market_localization_add_market TINYINT DEFAULT 0 AFTER single_market_production_template_set;
ALTER TABLE orders_static_motion ADD COLUMN single_market_localization_add_logo TINYINT DEFAULT 0 AFTER single_market_localization_add_market;
ALTER TABLE orders_static_motion ADD COLUMN single_market_localization_additional_instructions TEXT DEFAULT NULL AFTER single_market_localization_add_logo;
ALTER TABLE orders_static_motion ADD COLUMN single_market_custom_size_standard TINYINT DEFAULT 0 AFTER single_market_localization_additional_instructions;
ALTER TABLE orders_static_motion ADD COLUMN custom_sizes_json TEXT DEFAULT NULL AFTER single_market_custom_size_standard;
ALTER TABLE orders_static_motion ADD COLUMN single_market_custom_size_spec_sheet TINYINT DEFAULT 0 AFTER custom_sizes_json;
ALTER TABLE orders_static_motion ADD COLUMN custom_spec_sheet_json TEXT DEFAULT NULL AFTER single_market_custom_size_spec_sheet;
ALTER TABLE orders_static_motion ADD COLUMN single_market_custom_sizes_additional_instructions TEXT DEFAULT NULL AFTER custom_spec_sheet_json;
ALTER TABLE orders_static_motion ADD COLUMN tour_id INT NULL AFTER single_market_custom_sizes_additional_instructions;
ALTER TABLE orders_static_motion ADD COLUMN venue_id INT NULL AFTER tour_id;

-- Add new animated asset fields for orders_static_motion table
ALTER TABLE orders_static_motion ADD COLUMN animated_asset_social_banner TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_asset_social TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_asset_banner TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_localization_add_ticketing_link TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_localization_add_logo TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_localization_additional_instructions TEXT DEFAULT NULL;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_size_standard TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_size_spec_sheet TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_sizes_localization_add_ticketing_link TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_sizes_localization_add_logo TINYINT DEFAULT 0;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_sizes_additional_instructions TEXT DEFAULT NULL;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_size_standard_json TEXT DEFAULT NULL;
ALTER TABLE orders_static_motion ADD COLUMN animated_assets_custom_size_spec_sheet_json TEXT DEFAULT NULL;
ALTER TABLE orders_static_motion ADD COLUMN upload_notes TEXT DEFAULT NULL;

-- Note: orders_audio_video already has most fields including:
-- promoter_name, promoter_company, promoter_email, promoter_phone (lines 144-147)
-- tour_id and venue_id were added in earlier migrations (lines 386-387)

-- Add missing delivery fields for AV orders that weren't in the original schema
-- ALTER TABLE orders_audio_video ADD COLUMN comcast_hd_station VARCHAR(255) DEFAULT NULL;
-- ALTER TABLE orders_audio_video ADD COLUMN comcast_sd_station VARCHAR(255) DEFAULT NULL;

-- Add indexes for the tour_id and venue_id foreign keys
CREATE INDEX idx_orders_static_motion_tour_id ON orders_static_motion(tour_id);
CREATE INDEX idx_orders_static_motion_venue_id ON orders_static_motion(venue_id);

CREATE INDEX idx_orders_audio_video_tour_id ON orders_audio_video(tour_id);
CREATE INDEX idx_orders_audio_video_venue_id ON orders_audio_video(venue_id);

-- Commented out: Remove unused fields that don't have corresponding form inputs
-- Uncomment these if you want to remove fields that aren't being used in the forms:

-- Remove unused notes fields (no form inputs use name="notes")
-- ALTER TABLE orders_static_motion DROP COLUMN notes;
-- ALTER TABLE orders_audio_video DROP COLUMN notes;

-- Remove JSON fields that are auto-populated by backend (no direct form inputs)
-- Note: These may still be needed for storing processed array data from forms
-- ALTER TABLE orders_static_motion DROP COLUMN custom_sizes_json;
-- ALTER TABLE orders_static_motion DROP COLUMN custom_spec_sheet_json;
-- ALTER TABLE orders_static_motion DROP COLUMN animated_assets_custom_size_standard_json;
-- ALTER TABLE orders_static_motion DROP COLUMN animated_assets_custom_size_spec_sheet_json;

-- Rename custom_sizes_json to single_market_custom_size_standard_json
ALTER TABLE orders_static_motion CHANGE COLUMN custom_sizes_json single_market_custom_size_standard_json TEXT DEFAULT NULL;

-- Rename custom_spec_sheet_json to single_market_custom_size_spec_sheet_json
ALTER TABLE orders_static_motion CHANGE COLUMN custom_spec_sheet_json single_market_custom_size_spec_sheet_json TEXT DEFAULT NULL;

-- Remove spot matrix JSON fields (populated by JavaScript, not direct form input)
-- Note: These are likely still needed for storing the processed spot data
-- ALTER TABLE orders_audio_video DROP COLUMN audio_spots_json;
-- ALTER TABLE orders_audio_video DROP COLUMN video_spots_json;
