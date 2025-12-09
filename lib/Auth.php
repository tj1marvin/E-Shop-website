<?php
namespace Lib;

class Auth {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    public function authenticate($email, $password) {
        try {
            $stmt = $this->db->prepare("SELECT id, password, user_role, username, email FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                Session::set('user_id', $user['id']);
                Session::set('user_role', $user['user_role']);
                Session::set('username', $user['username']);
                Session::set('email', $user['email']);
                Session::set('loggedin', true);
                Session::regenerate(); // Prevent session fixation
                return true;
            }
            return false;
        } catch (\PDOException $e) {
            error_log("Authentication error: " . $e->getMessage());
            return false;
        }
    }
    
    public function logout() {
        Session::destroy();
    }
    
    public function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    
    public function requireLogin() {
        if (!Session::isLoggedIn()) {
            header('Location: /login.php');
            exit;
        }
    }
    
    public function requireAdmin() {
        if (!Session::isAdmin()) {
            header('Location: /unauthorized.php');
            exit;
        }
    }
}