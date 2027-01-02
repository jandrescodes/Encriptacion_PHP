<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Flash;
use App\Model\ActivityLog;
use App\Model\User;
use App\Model\UserSession;
use App\Service\PasswordPolicy;
use App\Service\UserValidator;

class ProfileController extends Controller
{
    private User $userModel;

    public function __construct(\mysqli $connection)
    {
        parent::__construct($connection);
        $this->userModel = new User($connection);
    }

    public function profile(): void
    {
        $id = (int) $_SESSION['user_id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
            $this->verifyCsrf('/profile');

            $data = [
                'first_name' => $_POST['first_name'] ?? '',
                'last_name'  => $_POST['last_name']  ?? '',
                'email'      => $_POST['email']       ?? '',
                'username'   => $_POST['username']    ?? '',
            ];

            $error = (new UserValidator($this->userModel))->validate($data, $id, emailRequired: true);

            if ($error) {
                Flash::error($error);
                $this->redirect('/profile');
            }

            if ($this->userModel->updateProfile($id, $data)) {
                $_SESSION['name']    = $data['first_name'];
                Flash::success('Profile updated successfully');
            } else {
                Flash::error('Failed to update profile');
            }

            $this->redirect('/profile');
        }

        $user = $this->userModel->getById($id);

        $this->render('profile/index.php', [
            'pageTitle' => 'My Profile — SecureAuth',
            'user'      => $user,
        ], protected: true);
    }

    public function changePassword(): void
    {
        $id             = (int) $_SESSION['user_id'];
        $current        = $_POST['current_password'] ?? '';
        $new            = $_POST['new_password']     ?? '';
        $confirm        = $_POST['confirm_password'] ?? '';

        if (!isset($_POST['change_password'])) {
            $this->redirect('/profile');
        }

        $this->verifyCsrf('/profile');

        if ($policyError = PasswordPolicy::validate($new)) {
            Flash::error($policyError);
            $this->redirect('/profile');
        }

        if ($new !== $confirm) {
            Flash::error('New password and confirmation do not match');
            $this->redirect('/profile');
        }

        $user = $this->userModel->getById($id);

        if (!$user) {
            Flash::error('User not found');
            $this->redirect('/profile');
        }

        if (User::hasPassword($user) && !password_verify($current, $user['password'])) {
            Flash::error('Current password is incorrect');
            $this->redirect('/profile');
        }

        if ($this->userModel->updatePasswordProfile($id, $new)) {
            $currentHash = hash('sha256', $_SESSION['session_token'] ?? '');
            (new UserSession($this->connection))->revokeAllExcept($id, $currentHash);
            $this->userModel->clearRememberToken($id);
            $this->audit->record(ActivityLog::EVENT_PASSWORD_CHANGED, 'Password set via profile', $id);
            Flash::success('Password updated successfully');
        } else {
            Flash::error('Failed to update password');
        }

        $this->redirect('/profile');
    }
}
