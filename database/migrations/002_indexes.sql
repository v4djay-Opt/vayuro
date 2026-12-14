ALTER TABLE orders ADD INDEX idx_orders_tracking_hash (tracking_token_hash);
ALTER TABLE commission_entries ADD INDEX idx_commission_status_created (status, created_at);
ALTER TABLE variants ADD INDEX idx_variants_stock (active, stock_on_hand);
