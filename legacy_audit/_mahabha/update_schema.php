<?php
require 'config.php';

// Add new columns to receivers if not exist
$conn->query("ALTER TABLE receivers ADD COLUMN hn_number VARCHAR(100) NULL AFTER reg_number");

// Add new columns to donations if not exist
$conn->query("ALTER TABLE donations ADD COLUMN donor_whatsapp VARCHAR(20) NULL AFTER donor_phone");
$conn->query("ALTER TABLE donations ADD COLUMN donor_address TEXT NULL AFTER donor_whatsapp");
$conn->query("ALTER TABLE donations ADD COLUMN month_plan VARCHAR(50) NULL AFTER amount");

echo "Database schema updated successfully!\n";
