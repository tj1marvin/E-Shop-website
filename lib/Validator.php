<?php
namespace Lib;

class Validator {
    private $errors = [];
    
    public function validate($data, $rules) {
        foreach ($rules as $field => $rule) {
            if (!isset($data[$field])) {
                $this->errors[$field] = "Field is required";
                continue;
            }
            
            $value = $data[$field];
            
            foreach ($rule as $validation => $constraint) {
                switch ($validation) {
                    case 'required':
                        if (empty($value) && $constraint) {
                            $this->errors[$field] = "Field is required";
                        }
                        break;
                        
                    case 'email':
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $this->errors[$field] = "Invalid email format";
                        }
                        break;
                        
                    case 'min':
                        if (strlen($value) < $constraint) {
                            $this->errors[$field] = "Minimum length is $constraint characters";
                        }
                        break;
                        
                    case 'max':
                        if (strlen($value) > $constraint) {
                            $this->errors[$field] = "Maximum length is $constraint characters";
                        }
                        break;
                        
                    case 'matches':
                        if ($value !== $data[$constraint]) {
                            $this->errors[$field] = "Does not match $constraint field";
                        }
                        break;
                }
            }
        }
        
        return empty($this->errors);
    }
    
    public function getErrors() {
        return $this->errors;
    }
    
    public static function sanitize($data) {
        if (is_array($data)) {
            return array_map([self::class, 'sanitize'], $data);
        }
        return htmlspecialchars(strip_tags($data), ENT_QUOTES, 'UTF-8');
    }
}