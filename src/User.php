<?php
declare(strict_types=1);
namespace ContentLab;

use PDOException;

final class User extends Repository
{
    public function login(array $data): array
    {
        $login=Validator::text($data['login']??'', 'login',1,32);
        $password=Validator::text($data['password']??'', 'password',1,255,false);
        $user=$this->query('SELECT id,login,password_hash,full_name,role FROM users WHERE login=?',[$login])->fetch();
        if (!$user || !password_verify($password,$user['password_hash'])) throw new ApiException(401,'Invalid login or password.');
        Session::signIn($user);
        return ['message'=>'Signed in.','role'=>$user['role']];
    }

    public function register(array $data): array
    {
        $login=Validator::text($data['login']??'', 'login',6,32);
        if (!preg_match('/^[A-Za-z0-9]{6,32}$/D',$login)) Validator::fail('login','Use 6-32 Latin letters or digits.');
        $password=Validator::text($data['password']??'', 'password',8,72,false);
        if (strlen($password)>72) Validator::fail('password','Password must be at most 72 bytes.');
        $name=Validator::fullName($data['full_name']??'');
        $phone=Validator::phone($data['phone']??'');
        $email=Validator::email($data['email']??'');
        if (($data['consent']??false)!==true) Validator::fail('consent','Consent is required.');
        try {
            $this->query('INSERT INTO users(login,password_hash,full_name,phone,email,consent_at) VALUES(?,?,?,?,?,NOW())',[$login,password_hash($password,PASSWORD_DEFAULT),$name,$phone,$email]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1]??0)===1062) throw new ApiException(409,'Login or email already exists.','login');
            throw $e;
        }
        Session::signIn(['id'=>$this->pdo->lastInsertId(),'role'=>'client','full_name'=>$name]);
        return ['message'=>'Account created.','role'=>'client'];
    }

    public function profile(int $id): array
    {
        $profile=$this->query('SELECT login,full_name,phone,email FROM users WHERE id=?',[$id])->fetch();
        if (!$profile) throw new ApiException(404,'User not found.');
        return ['profile'=>$profile];
    }

    public function update(int $id,array $data): array
    {
        $name=Validator::fullName($data['full_name']??'');
        $phone=Validator::phone($data['phone']??'');
        $email=Validator::email($data['email']??'');
        $password=Validator::text($data['password']??'', 'password',0,72,false);
        if ($password!=='' && (strlen($password)<8 || strlen($password)>72)) Validator::fail('password','Password must contain 8-72 bytes.');
        try {
            if ($password!=='') $this->query('UPDATE users SET full_name=?,phone=?,email=?,password_hash=? WHERE id=?',[$name,$phone,$email,password_hash($password,PASSWORD_DEFAULT),$id]);
            else $this->query('UPDATE users SET full_name=?,phone=?,email=? WHERE id=?',[$name,$phone,$email,$id]);
        } catch(PDOException $e) {
            if ((int)($e->errorInfo[1]??0)===1062) throw new ApiException(409,'Email already in use.','email');
            throw $e;
        }
        $_SESSION['user']['full_name']=$name;
        return ['message'=>'Profile updated.'];
    }
}
