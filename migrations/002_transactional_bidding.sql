-- Existing assignments receive a compatibility increment of R1.00.
ALTER TABLE auction_items
    ADD COLUMN minimum_increment_cents BIGINT UNSIGNED NOT NULL DEFAULT 100,
    ADD COLUMN accepted_bid_id BIGINT UNSIGNED DEFAULT NULL,
    ADD COLUMN accepted_at DATETIME DEFAULT NULL,
    ADD COLUMN accepted_by_admin_id INT UNSIGNED DEFAULT NULL,
    ADD COLUMN reserve_waived TINYINT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE bids ADD UNIQUE KEY bids_id_item (id, auction_item_id);

ALTER TABLE auction_items
    ADD KEY auction_items_accepted_bid_item (accepted_bid_id, id),
    ADD KEY auction_items_accepting_admin (accepted_by_admin_id),
    ADD CONSTRAINT auction_items_accepted_bid_fk FOREIGN KEY (accepted_bid_id, id)
        REFERENCES bids (id, auction_item_id),
    ADD CONSTRAINT auction_items_accepting_admin_fk FOREIGN KEY (accepted_by_admin_id)
        REFERENCES users (id);

ALTER TABLE auction_items ALTER COLUMN minimum_increment_cents DROP DEFAULT;
