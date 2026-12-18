<?php

function isProtectedAdminAccount(array $user): bool
{
    return !empty($user['is_superadmin'])
        || strcasecmp((string)($user['username'] ?? ''), 'superaddmin') === 0;
}

function redirectToUserManagement(): void
{
    header('Location: ?admin=users');
    exit();
}

function getUserManagementDepartments(PDO $pdo): array
{
    try {
        return $pdo->query('SELECT id, dept_name FROM departments ORDER BY dept_name ASC')
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Unable to load user departments: ' . $e->getMessage());
        return [];
    }
}

function getManagedUserById(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, username, department, is_superadmin FROM users WHERE id = ?'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return $user ?: null;
}

function getManagedUsers(PDO $pdo, string $role, string $department): array
{
    $columns = 'id, username, fullname, department, role, created_at, is_superadmin';

    if ($role === 'admin') {
        $stmt = $pdo->query("SELECT {$columns} FROM users ORDER BY id DESC");
    } else {
        $stmt = $pdo->prepare("SELECT {$columns} FROM users WHERE department = ? ORDER BY id DESC");
        $stmt->execute([$department]);
    }

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
