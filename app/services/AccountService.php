<?php
// Small account actions for the logged-in customer. More will be added here (settings, deactivation).

class AccountService
{
    // Remembers whether the customer has finished (or wants to replay) the first-time guide
    public static function setTutorialCompleted(int $userId, bool $completed): void
    {
        $stmt = Database::getConnection()->prepare('UPDATE users SET tutorial_completed = :completed WHERE id = :id');
        $stmt->execute([':completed' => $completed ? 1 : 0, ':id' => $userId]);
    }
}