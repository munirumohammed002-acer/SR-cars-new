-- REVISED SQL CODE: STRICT SCHEMA ADHERENCE
-- Fixed: Data type consistency for Foreign Key constraints

CREATE TABLE Users (
    user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone_number VARCHAR(50),
    password_hash VARCHAR(255) NOT NULL,
    user_role ENUM('Customer', 'Owner', 'Admin') NOT NULL,
    mfa_enabled BOOLEAN DEFAULT FALSE,
    registration_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    email_verification_code VARCHAR(6),
    email_verification_expires DATETIME,
    email_verified_at DATETIME DEFAULT NULL,
    email_verification_attempts INT UNSIGNED DEFAULT 0,
    account_status ENUM('Active', 'Suspended', 'Pending') DEFAULT 'Pending'
);

CREATE TABLE User_Profiles (
    profile_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    full_name VARCHAR(255),
    bio TEXT,
    profile_photo_url VARCHAR(255),
    business_settings JSON,
    CONSTRAINT fk_user_profile FOREIGN KEY (user_id) REFERENCES Users(user_id) ON DELETE CASCADE
);

CREATE TABLE Identity_Verifications (
    verification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    id_type VARCHAR(100),
    id_document_url VARCHAR(255),
    biometric_match_status BOOLEAN DEFAULT FALSE,
    age_validated BOOLEAN DEFAULT FALSE,
    verification_status ENUM('Pending', 'Verified', 'Rejected') DEFAULT 'Pending',
    CONSTRAINT fk_user_id_verification FOREIGN KEY (user_id) REFERENCES Users(user_id) ON DELETE CASCADE
);

CREATE TABLE Vehicles (
    vehicle_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    owner_id BIGINT UNSIGNED NOT NULL,
    vin VARCHAR(100) UNIQUE,
    make VARCHAR(100),
    model VARCHAR(100),
    year INT,
    transmission ENUM('Manual', 'Automatic'),
    fuel_type VARCHAR(50),
    physical_inspection_status BOOLEAN DEFAULT FALSE,
    base_rate DECIMAL(10, 2),
    instant_book_enabled BOOLEAN DEFAULT FALSE,
    status ENUM('Active', 'Idle', 'Service') DEFAULT 'Idle',
    CONSTRAINT fk_vehicle_owner FOREIGN KEY (owner_id) REFERENCES Users(user_id) ON DELETE CASCADE
);

CREATE TABLE Vehicle_Verifications (
    vehicle_v_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    ownership_doc_url VARCHAR(255),
    maintenance_history_log TEXT,
    validation_photos_url VARCHAR(255),
    verification_status ENUM('Pending', 'Verified', 'Rejected') DEFAULT 'Pending',
    CONSTRAINT fk_vehicle_verification FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE
);

CREATE TABLE Insurance_Policies (
    policy_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    coverage_tier VARCHAR(100),
    liability_terms TEXT,
    status BOOLEAN DEFAULT TRUE,
    CONSTRAINT fk_vehicle_insurance FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE
);

CREATE TABLE Chauffeurs (
    chauffeur_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(255),
    license_number VARCHAR(100) UNIQUE,
    hourly_rate DECIMAL(10, 2),
    availability_status BOOLEAN DEFAULT TRUE
);

CREATE TABLE Bookings (
    booking_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    chauffeur_id BIGINT UNSIGNED,
    start_date DATETIME NOT NULL,
    end_date DATETIME NOT NULL,
    chauffeur_toggle BOOLEAN DEFAULT FALSE,
    booking_status ENUM('Pending', 'Confirmed', 'Active', 'Completed', 'Cancelled') DEFAULT 'Pending',
    CONSTRAINT fk_booking_customer FOREIGN KEY (customer_id) REFERENCES Users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_booking_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE RESTRICT,
    CONSTRAINT fk_booking_chauffeur FOREIGN KEY (chauffeur_id) REFERENCES Chauffeurs(chauffeur_id) ON DELETE SET NULL
);

CREATE TABLE Booking_Inspections (
    inspection_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    inspection_type ENUM('pre_rental', 'post_rental') NOT NULL,
    mileage INT UNSIGNED,
    fuel_level VARCHAR(50),
    exterior_condition TEXT,
    interior_condition TEXT,
    inspection_notes LONGTEXT,
    photos_json JSON,
    conducted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    owner_id BIGINT UNSIGNED,
    CONSTRAINT fk_booking_inspection FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_owner FOREIGN KEY (owner_id) REFERENCES Users(user_id) ON DELETE CASCADE
);

CREATE TABLE Transactions (
    transaction_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    base_vehicle_cost DECIMAL(10, 2),
    chauffeur_cost DECIMAL(10, 2),
    service_fees DECIMAL(10, 2),
    insurance_fees DECIMAL(10, 2),
    total_price DECIMAL(10, 2),
    payment_method ENUM('MOMO', 'CARD') DEFAULT 'MOMO',
    payment_status ENUM('Escrow', 'Paid', 'Refunded'),
    momo_transaction_ref VARCHAR(255),
    CONSTRAINT fk_transaction_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE
);

CREATE TABLE Reviews (
    review_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    rating_score INT,
    cleanliness_score INT,
    communication_score INT,
    reliability_score INT,
    comment TEXT,
    CONSTRAINT fk_review_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
    CONSTRAINT fk_reviewer FOREIGN KEY (reviewer_id) REFERENCES Users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_review_subject FOREIGN KEY (subject_id) REFERENCES Users(user_id) ON DELETE CASCADE
);

CREATE TABLE GPS_Telemetry (
    telemetry_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    current_latitude DECIMAL(10, 8),
    current_longitude DECIMAL(11, 8),
    route_history JSON,
    geofence_violation BOOLEAN DEFAULT FALSE,
    CONSTRAINT fk_telemetry_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE
);

CREATE TABLE Support_Tickets (
    ticket_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    subject VARCHAR(255),
    description TEXT,
    status ENUM('Open', 'In_Progress', 'Resolved') DEFAULT 'Open',
    escalation_level VARCHAR(50) DEFAULT NULL,
    assigned_admin_id BIGINT UNSIGNED DEFAULT NULL,
    CONSTRAINT fk_support_user FOREIGN KEY (user_id) REFERENCES Users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_support_assigned_admin FOREIGN KEY (assigned_admin_id) REFERENCES Users(user_id) ON DELETE SET NULL
);

CREATE TABLE Admin_Notifications (
    notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    recipient_role VARCHAR(50) NOT NULL DEFAULT 'Admin',
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(50) NOT NULL DEFAULT 'System',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE Support_Case_Notes (
    note_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ticket_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED DEFAULT NULL,
    note_content TEXT NOT NULL,
    escalation_level VARCHAR(50) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_support_case_ticket FOREIGN KEY (ticket_id) REFERENCES Support_Tickets(ticket_id) ON DELETE CASCADE,
    CONSTRAINT fk_support_case_admin FOREIGN KEY (admin_id) REFERENCES Users(user_id) ON DELETE SET NULL
);

CREATE TABLE Vehicle_Inspection_Notes (
    inspection_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    note_content LONGTEXT NOT NULL,
    document_type VARCHAR(100),
    inspection_status ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vehicle_inspection_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id),
    CONSTRAINT fk_vehicle_inspection_admin FOREIGN KEY (admin_id) REFERENCES Users(user_id)
);

CREATE TABLE Admin_Tasks (
    task_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    assigned_by BIGINT UNSIGNED NOT NULL,
    assigned_to BIGINT UNSIGNED NOT NULL,
    task_type VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100),
    entity_id BIGINT UNSIGNED,
    title VARCHAR(255) NOT NULL,
    description LONGTEXT,
    priority ENUM('Low', 'Medium', 'High', 'Critical') DEFAULT 'Medium',
    status ENUM('Pending', 'In_Progress', 'Completed', 'Overdue') DEFAULT 'Pending',
    due_date DATETIME,
    completed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_task_assigned_by FOREIGN KEY (assigned_by) REFERENCES Users(user_id),
    CONSTRAINT fk_task_assigned_to FOREIGN KEY (assigned_to) REFERENCES Users(user_id)
);

CREATE TABLE Admin_Audit_Log (
    log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NULL,
    entity_id BIGINT UNSIGNED NULL,
    details TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES Users(user_id) ON DELETE SET NULL
);

CREATE TABLE Cart_Items (
    cart_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    vehicle_id BIGINT UNSIGNED NOT NULL,
    chauffeur_selected BOOLEAN DEFAULT FALSE,
    temp_start_date DATETIME,
    temp_end_date DATETIME,
    pickup_location VARCHAR(255),
    CONSTRAINT fk_cart_customer FOREIGN KEY (customer_id) REFERENCES Users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_cart_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE
);