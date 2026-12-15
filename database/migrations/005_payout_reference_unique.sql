ALTER TABLE payouts
  ADD UNIQUE KEY uq_payouts_paid_reference (paid_reference);
