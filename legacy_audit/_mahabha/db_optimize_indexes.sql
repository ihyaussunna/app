-- ========================================================
-- AL MAHABAH - Database Performance Optimization Indexes
-- Safe, idempotent execution for Hostinger MySQL / MariaDB
-- ========================================================

-- 1. RECEIVERS TABLE INDEXES
-- Optimizes login auth (class_name + hn_number) and class-wise campaigner lists
ALTER TABLE `receivers` 
    ADD INDEX IF NOT EXISTS `idx_receivers_class_hn` (`class_name`, `hn_number`),
    ADD INDEX IF NOT EXISTS `idx_receivers_class_name` (`class_name`, `name`);

-- 2. DONATIONS TABLE INDEXES
-- Optimizes receiver sums, status checks, and monthly calculations
ALTER TABLE `donations` 
    ADD INDEX IF NOT EXISTS `idx_donations_receiver_status_amt` (`receiver_id`, `status`, `amount`),
    ADD INDEX IF NOT EXISTS `idx_donations_receiver_id` (`receiver_id`, `id`),
    ADD INDEX IF NOT EXISTS `idx_donations_receiver_verified` (`receiver_id`, `is_verified`),
    ADD INDEX IF NOT EXISTS `idx_donations_created_status_amt` (`created_at`, `status`, `amount`),
    ADD INDEX IF NOT EXISTS `idx_donations_verified_created` (`is_verified`, `created_at`, `amount`),
    ADD INDEX IF NOT EXISTS `idx_donations_donor_name` (`donor_name`(50)),
    ADD INDEX IF NOT EXISTS `idx_donations_donor_phone` (`donor_phone`(20)),
    ADD INDEX IF NOT EXISTS `idx_donations_month` (`donation_month`);

-- 3. MESSAGES TABLE INDEXES
-- Optimizes unread message counts in student portal
ALTER TABLE `messages` 
    ADD INDEX IF NOT EXISTS `idx_messages_receiver_read` (`receiver_id`, `is_read`);

-- 4. ANALYZE TABLES TO UPDATE QUERY OPTIMIZER STATISTICS
ANALYZE TABLE `receivers`, `donations`, `messages`, `classes`;
