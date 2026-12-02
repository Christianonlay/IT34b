ALTER TABLE users
    ADD COLUMN user_google_id     VARCHAR(255) UNIQUE NULL AFTER user_password,
    ADD COLUMN user_auth_provider ENUM('local','google') NOT NULL DEFAULT 'local' AFTER user_role,
    ADD COLUMN user_avatar_url    VARCHAR(255) NULL AFTER user_auth_provider;

ALTER TABLE users MODIFY user_password VARCHAR(255) NULL;