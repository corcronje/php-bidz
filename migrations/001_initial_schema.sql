CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role ENUM('admin','bidder') NOT NULL DEFAULT 'bidder',
    is_blocked TINYINT UNSIGNED NOT NULL DEFAULT 0,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    company VARCHAR(190) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    address_line1 VARCHAR(190) DEFAULT NULL,
    address_line2 VARCHAR(190) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    region VARCHAR(100) DEFAULT NULL,
    postal_code VARCHAR(30) DEFAULT NULL,
    country VARCHAR(100) DEFAULT NULL,
    terms_version VARCHAR(50) DEFAULT NULL,
    terms_accepted_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE auctions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(190) NOT NULL,
    description TEXT,
    status ENUM('scheduled','active','closed') NOT NULL DEFAULT 'scheduled',
    starts_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY auctions_status_start (status, starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE equipment_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(190) NOT NULL,
    description TEXT,
    manufacturer VARCHAR(100) DEFAULT NULL,
    model VARCHAR(100) DEFAULT NULL,
    serial_number VARCHAR(100) DEFAULT NULL,
    manufacture_year SMALLINT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE equipment_images (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    equipment_item_id INT UNSIGNED NOT NULL,
    storage_path VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type ENUM('image/jpeg') NOT NULL DEFAULT 'image/jpeg',
    byte_size INT UNSIGNED NOT NULL,
    width INT UNSIGNED DEFAULT NULL,
    height INT UNSIGNED DEFAULT NULL,
    display_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY equipment_images_item_order (equipment_item_id, display_order),
    CONSTRAINT equipment_images_item_fk FOREIGN KEY (equipment_item_id)
        REFERENCES equipment_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE lots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    auction_id INT UNSIGNED NOT NULL,
    lot_number VARCHAR(50) NOT NULL,
    title VARCHAR(190) NOT NULL,
    description TEXT,
    PRIMARY KEY (id),
    UNIQUE KEY lots_auction_number (auction_id, lot_number),
    UNIQUE KEY lots_id_auction (id, auction_id),
    CONSTRAINT lots_auction_fk FOREIGN KEY (auction_id) REFERENCES auctions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE auction_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    auction_id INT UNSIGNED NOT NULL,
    lot_id INT UNSIGNED NOT NULL,
    equipment_item_id INT UNSIGNED NOT NULL,
    reserve_cents BIGINT UNSIGNED DEFAULT NULL,
    minimum_opening_cents BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','active','sold','unsold','withdrawn') NOT NULL DEFAULT 'pending',
    PRIMARY KEY (id),
    UNIQUE KEY auction_items_auction_item (auction_id, equipment_item_id),
    KEY auction_items_lot_auction (lot_id, auction_id),
    KEY auction_items_item (equipment_item_id),
    CONSTRAINT auction_items_lot_fk FOREIGN KEY (lot_id, auction_id)
        REFERENCES lots (id, auction_id),
    CONSTRAINT auction_items_item_fk FOREIGN KEY (equipment_item_id)
        REFERENCES equipment_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE bids (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    auction_item_id INT UNSIGNED NOT NULL,
    bidder_id INT UNSIGNED NOT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL,
    placed_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY bids_item_amount (auction_item_id, amount_cents),
    KEY bids_bidder_time (bidder_id, placed_at),
    CONSTRAINT bids_item_fk FOREIGN KEY (auction_item_id) REFERENCES auction_items (id),
    CONSTRAINT bids_bidder_fk FOREIGN KEY (bidder_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE auction_interests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    auction_id INT UNSIGNED NOT NULL,
    bidder_id INT UNSIGNED NOT NULL,
    reminder_requested TINYINT UNSIGNED NOT NULL DEFAULT 0,
    reminder_sent_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY auction_interests_auction_bidder (auction_id, bidder_id),
    KEY auction_interests_bidder (bidder_id),
    CONSTRAINT auction_interests_auction_fk FOREIGN KEY (auction_id) REFERENCES auctions (id),
    CONSTRAINT auction_interests_bidder_fk FOREIGN KEY (bidder_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE mail_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    dedupe_key VARCHAR(190) DEFAULT NULL,
    recipient VARCHAR(190) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL,
    last_attempt_at DATETIME DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    last_error TEXT,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY mail_queue_dedupe (dedupe_key),
    KEY mail_queue_ready (status, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
