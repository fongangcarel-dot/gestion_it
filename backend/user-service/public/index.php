<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) respond(400, ['error' => 'Request body must be a JSON object']);
    return $data;
}

function currentUser(PDO $pdo): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
    $sessionUser = $_SESSION['user'] ?? null;
    if (!is_array($sessionUser) || !isset($sessionUser['id'])) return null;
    $stmt = $pdo->prepare("SELECT id, role, status FROM users WHERE id = ? AND status = 'active'");
    $stmt->execute([(int) $sessionUser['id']]);
    return $stmt->fetch() ?: null;
}

function requireRole(?array $user, array $roles): void
{
    if (!$user) respond(401, ['error' => 'Authentication required']);
    if (!in_array($user['role'] ?? '', $roles, true)) respond(403, ['error' => 'Insufficient permissions']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = trim((string) ($_GET['route'] ?? ''), '/');
if ($method === 'GET' && in_array($route, ['', 'health'], true)) respond(200, ['service'=>'user-management','status'=>'ready']);

try {
    require_once dirname(__DIR__) . '/config/database.php';
    $pdo = userServicePdo();
    $body = in_array($method, ['POST','PUT','PATCH'], true) ? input() : [];
    $user = null;

    if ($route === 'login' && $method === 'POST') {
        $email = filter_var($body['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (!$email || !is_string($body['password'] ?? null)) respond(422, ['error'=>'Valid email and password are required']);
        $stmt = $pdo->prepare("SELECT id, department_id, first_name, last_name, email, phone, password, role, status FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]); $account = $stmt->fetch();
        if (!$account || $account['status'] !== 'active' || !password_verify($body['password'], $account['password'])) respond(401, ['error'=>'Invalid credentials']);
        unset($account['password']);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_strict_mode'=>true]);
        session_regenerate_id(true); $_SESSION['user'] = $account;
        respond(200, ['data'=>$account]);
    }
    if ($route === 'logout' && $method === 'POST') {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $_SESSION = []; session_destroy(); respond(200, ['message'=>'Signed out']);
    }

    $user = currentUser($pdo);
    if ($route === 'departments' && $method === 'GET') {
        requireRole($user, ['admin','technician','employee']);
        respond(200, ['data'=>$pdo->query('SELECT id,name,description,created_at FROM departments ORDER BY name')->fetchAll()]);
    }
    if ($route === 'departments' && $method === 'POST') {
        requireRole($user, ['admin']); $name = trim((string)($body['name'] ?? ''));
        if ($name === '') respond(422,['error'=>'Department name is required']);
        $stmt=$pdo->prepare('INSERT INTO departments (name,description) VALUES (?,?)'); $stmt->execute([$name,$body['description'] ?? null]);
        respond(201,['data'=>['id'=>(int)$pdo->lastInsertId(),'name'=>$name]]);
    }
    if (preg_match('#^departments/(\d+)$#', $route, $departmentMatch)) {
        requireRole($user, ['admin']);
        $departmentId = (int) $departmentMatch[1];
        if ($method === 'GET') {
            $statement = $pdo->prepare('SELECT id,name,description,created_at FROM departments WHERE id=?');
            $statement->execute([$departmentId]);
            $department = $statement->fetch();
            if (!$department) respond(404, ['error'=>'Department not found']);
            respond(200, ['data'=>$department]);
        }
        if (in_array($method, ['PATCH','PUT'], true)) {
            $fields = ['name','description']; $set = []; $values = [];
            foreach ($fields as $field) if (array_key_exists($field, $body)) {
                if ($field === 'name' && trim((string)$body[$field]) === '') respond(422, ['error'=>'Department name cannot be empty']);
                $set[] = "$field=?"; $values[] = $field === 'name' ? trim((string)$body[$field]) : $body[$field];
            }
            if (!$set) respond(422, ['error'=>'No editable fields provided']);
            $values[] = $departmentId;
            $statement = $pdo->prepare('UPDATE departments SET '.implode(',', $set).' WHERE id=?');
            $statement->execute($values);
            if (!$statement->rowCount()) respond(404, ['error'=>'Department not found or unchanged']);
            respond(200, ['message'=>'Department updated']);
        }
        if ($method === 'DELETE') {
            $statement = $pdo->prepare('DELETE FROM departments WHERE id=?');
            $statement->execute([$departmentId]);
            if (!$statement->rowCount()) respond(404, ['error'=>'Department not found']);
            respond(200, ['message'=>'Department deleted']);
        }
    }
    if ($route === 'users' && $method === 'POST') {
        $isSelfRegistration = !$user;
        if (!$isSelfRegistration) requireRole($user, ['admin']);
        $first=trim((string)($body['first_name'] ?? '')); $last=trim((string)($body['last_name'] ?? ''));
        $email=filter_var($body['email'] ?? '', FILTER_VALIDATE_EMAIL); $password=$body['password'] ?? '';
        $role=$isSelfRegistration ? 'employee' : ($body['role'] ?? 'employee');
        $status=$isSelfRegistration ? 'inactive' : ($body['status'] ?? 'active');
        if ($first==='' || $last==='' || !$email || !is_string($password) || strlen($password)<10 || !in_array($role,['employee','technician','admin'],true)) respond(422,['error'=>'Provide names, valid email, password of at least 10 characters, and a valid role']);
        if (!in_array($status, ['active','inactive'], true)) respond(422, ['error'=>'Invalid account status']);
        $stmt=$pdo->prepare('INSERT INTO users (department_id,first_name,last_name,email,phone,password,role,status) VALUES (?,?,?,?,?,?,?,?)');
        try { $stmt->execute([$body['department_id'] ?? null,$first,$last,$email,$body['phone'] ?? null,password_hash($password,PASSWORD_DEFAULT),$role,$status]); }
        catch (PDOException $e) { if ($e->getCode()==='23000') respond(409,['error'=>'Email already exists']); throw $e; }
        respond(201,['data'=>['id'=>(int)$pdo->lastInsertId(),'first_name'=>$first,'last_name'=>$last,'email'=>$email,'role'=>$role,'status'=>$status]]);
    }
    if ($route === 'users' && $method === 'GET') {
        requireRole($user,['admin']); respond(200,['data'=>$pdo->query('SELECT id,department_id,first_name,last_name,email,phone,role,status,created_at FROM users ORDER BY last_name,first_name')->fetchAll()]);
    }
    if (preg_match('#^users/(\d+)$#',$route,$m)) {
        requireRole($user,['admin']); $id=(int)$m[1];
        if ($method==='GET') { $s=$pdo->prepare('SELECT id,department_id,first_name,last_name,email,phone,role,status,created_at FROM users WHERE id=?'); $s->execute([$id]); $row=$s->fetch(); if(!$row) respond(404,['error'=>'User not found']); respond(200,['data'=>$row]); }
        if (in_array($method,['PATCH','PUT'],true)) {
            $fields=['first_name','last_name','email','phone','department_id','role','status']; $set=[];$values=[];
            foreach($fields as $field) if(array_key_exists($field,$body)){
                if($field==='role'&&!in_array($body[$field],['employee','technician','admin'],true)) respond(422,['error'=>'Invalid role']);
                if($field==='status'&&!in_array($body[$field],['active','inactive'],true)) respond(422,['error'=>'Invalid status']);
                if($field==='email'&&!filter_var($body[$field], FILTER_VALIDATE_EMAIL)) respond(422,['error'=>'Invalid email']);
                if(in_array($field,['first_name','last_name'],true)&&trim((string)$body[$field])==='') respond(422,['error'=>'Names cannot be empty']);
                $set[]="$field = ?";$values[]=$body[$field];
            }
            if(isset($body['password']) && $body['password']!==''){if(!is_string($body['password'])||strlen($body['password'])<10) respond(422,['error'=>'Password must be at least 10 characters']);$set[]='password = ?';$values[]=password_hash($body['password'],PASSWORD_DEFAULT);}
            if(!$set) respond(422,['error'=>'No editable fields provided']);
            $values[]=$id;
            try {$s=$pdo->prepare('UPDATE users SET '.implode(',',$set).' WHERE id=?');$s->execute($values);}
            catch (PDOException $e) { if ($e->getCode()==='23000') respond(409,['error'=>'Email already exists']); throw $e; }
            if(!$s->rowCount()) { $check=$pdo->prepare('SELECT id FROM users WHERE id=?');$check->execute([$id]);if(!$check->fetch())respond(404,['error'=>'User not found']); }
            respond(200,['message'=>'User updated']);
        }
    }
    respond(404,['error'=>'Route not found']);
} catch (Throwable $e) {
    error_log($e->getMessage());
    $notConfigured = $e instanceof RuntimeException && $e->getMessage()==='User service database is not configured';
    respond($notConfigured ? 503 : 500, ['error'=>$notConfigured ? 'Service database is not configured' : 'User service request failed']);
}
