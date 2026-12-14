ALTER TABLE payouts
  ADD UNIQUE KEY IF NOT EXISTS uq_payouts_paid_reference (paid_reference);
