-- Run once on a database created before keys.claim_token existed:
--     php db/import.php db/migrations/002_keys_claim_token.sql
-- (A fresh database gets the column from schema.sql.)

ALTER TABLE `keys` ADD COLUMN claim_token CHAR(32) NULL;

ALTER TABLE `keys` ADD INDEX keys_claim_idx (claim_token);
