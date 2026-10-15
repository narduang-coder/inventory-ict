ALTER TABLE users
    ADD COLUMN is_superadmin TINYINT(1) NOT NULL DEFAULT 0;

UPDATE users
SET role = 'admin', is_superadmin = 1
WHERE username = 'superaddmin';

INSERT INTO users (username, password, fullname, role, department, is_superadmin)
SELECT
    'superaddmin',
    '$2y$10$51T5s1F/fXsu04F33exavuxRk3D/gXOV2vjc/9RvQm/NxzMmoLx0.',
    'Super Admin',
    'admin',
    '',
    1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM users WHERE username = 'superaddmin'
);