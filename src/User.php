<?php

class User {
    private $pdo;
    private $logger;

    public function __construct(PDO $pdo, Logger $logger) {
        $this->pdo = $pdo;
        $this->logger = $logger;
    }

    public function create(string $email, string $password): bool {
        $this->logger->info("Creating user with email: {$email}");
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users (email, password) VALUES (:email, :password)";
        $stmt = $this->pdo->prepare($sql);

        $result = $stmt->execute([
            ':email' => $email,
            ':password' => $hashedPassword,
        ]);

        if ($result) {
            $this->logger->info("User created successfully with email: {$email}");
        } else {
            $this->logger->error("Failed to create user with email: {$email}");
        }

        return $result;
    }

    public function findByEmail(string $email): ?array {
        $this->logger->info("Finding user by email: {$email}");
        $sql = "SELECT * FROM users WHERE email = :email";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['email' => $email]);

        $user = $stmt->fetch();

        if ($user) {
            $this->logger->info("User found with email: {$email}");
        } else {
            $this->logger->warning("User not found with email: {$email}");
        }

        return $user ?: null;
    }

    public function verifyPassword(string $password, string $hashedPassword): bool {
        return password_verify($password, $hashedPassword);
    }

    public function findById(int $id): ?array {
        $this->logger->info("Finding user by ID: {$id}");
        $sql = "SELECT * FROM users WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);

        $user = $stmt->fetch();

        if ($user) {
            $this->logger->info("User found with ID: {$id}");
        } else {
            $this->logger->warning("User not found with ID: {$id}");
        }

        return $user ?: null;
    }

    public function updateEmail(int $id, string $email): bool {
        $sql = "UPDATE users SET email = :email WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([
            ':id' => $id,
            ':email' => $email,
        ]);
    }

    public function updatePassword(int $id, string $password): bool {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $sql = "UPDATE users SET password = :password WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([
            ':id' => $id,
            ':password' => $hashedPassword,
        ]);
    }
}