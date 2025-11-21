<?php
session_start();
require "connection.php"; 

header("Content-Type: application/json; charset=utf-8");

function respond($ok, $message = "", $data = []) {
    echo json_encode(["success"=>$ok, "message"=>$message, "data"=>$data]);
    exit;
}


function check_csrf($token) {
    if (empty($token) || empty($_SESSION['af_csrf_token']) || !hash_equals($_SESSION['af_csrf_token'], $token)) {
        return false;
    }
    return true;
}


$action = $_POST['action'] ?? '';


try {
    switch ($action) {
        case 'create_user': create_user($pdo); break;
        case 'get_users': get_users($pdo); break;
        case 'record_sale': record_sale($pdo); break;
        case 'get_sales': get_sales($pdo); break;
        case 'get_sale_payouts': get_sale_payouts($pdo); break;
        case 'bulk_create_users': bulk_create_users($pdo); break;
        case 'delete_user': delete_user($pdo); break;
        case 'clear_database': clear_database($pdo); break;
        case 'get_commission_log': get_commission_log($pdo); break;
        default:
            respond(false, "Invalid action");
    }
} catch (Exception $e) {
    respond(false, "Server error: " . $e->getMessage());
}


function create_user($db) {

   
    $token = $_POST['csrf_token'] ?? '';
    if (!check_csrf($token)) {
        respond(false, "Invalid CSRF token");
    }

    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $parentId = ($_POST['parent_id'] !== '' ? intval($_POST['parent_id']) : null);

   
    if ($name === '') respond(false, "Name is required");
    if ($email === '') respond(false, "Email is required");
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(false, "Invalid email address");
    if ($password === '') respond(false, "Password is required");

    
    $check = $db->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
    $check->execute([':email' => $email]);

    if ($check->fetchColumn()) {
        respond(false, "Email already exists. Try another email.");
    }

 
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $db->prepare("
        INSERT INTO users 
        (name, email, password_hash, parent_id, total_sales, total_commission_distributed, total_commission_earned, wallet_balance, created_at) 
        VALUES 
        (:name, :email, :ph, :parent, 0,0,0,0, NOW())
    ");

    $stmt->execute([
        ':name'   => $name,
        ':email'  => $email,
        ':ph'     => $passwordHash,
        ':parent' => $parentId
    ]);

    respond(true, "User created");
}


function get_users($db) {
    $stmt = $db->query("SELECT u.id, u.name, u.email, u.parent_id, u.total_sales, u.total_commission_distributed, u.total_commission_earned, u.wallet_balance, p.name AS parent_name FROM users u LEFT JOIN users p ON p.id = u.parent_id ORDER BY u.id ASC");
    $rows = $stmt->fetchAll();
    respond(true, "OK", $rows);
}


function record_sale($db) {
    $token = $_POST['csrf_token'] ?? '';
    if (!check_csrf($token)) respond(false, "Invalid CSRF token");

    $userId = intval($_POST['user_id'] ?? 0);
    $amountRaw = $_POST['amount'] ?? '';
    if ($userId <= 0) respond(false, "Invalid user");
    if ($amountRaw === '') respond(false, "Amount required");

    $amount = filter_var($amountRaw, FILTER_VALIDATE_FLOAT);
    if ($amount === false || $amount <= 0) respond(false, "Invalid amount");

    $orderId = "ORD-" . date("YmdHis") . "-" . random_int(1000, 9999);

    try {
        $db->beginTransaction();

      
        $stmt = $db->prepare("INSERT INTO sales (user_id, order_id, amount, created_at) VALUES (:u, :o, :a, NOW())");
        $stmt->execute([':u'=>$userId, ':o'=>$orderId, ':a'=>$amount]);
        $saleId = $db->lastInsertId();

     
        $db->prepare("UPDATE users SET total_sales = total_sales + :amt WHERE id = :id")->execute([':amt'=>$amount, ':id'=>$userId]);

        $payouts = distribute_commission($db, $saleId, $userId, $amount);

      
        $totalDistributed = 0.0;
        foreach ($payouts as $p) { $totalDistributed += floatval($p['amount']); }
        $totalDistributed = round($totalDistributed, 2);

        $db->prepare("UPDATE users SET total_commission_distributed = total_commission_distributed + :d WHERE id = :id")->execute([':d'=>$totalDistributed, ':id'=>$userId]);

        $net = round($amount - $totalDistributed, 2);
        $db->prepare("UPDATE users SET wallet_balance = wallet_balance + :net WHERE id = :id")->execute([':net'=>$net, ':id'=>$userId]);

        
        $stmt = $db->prepare("SELECT wallet_balance FROM users WHERE id = :id");
        $stmt->execute([':id'=>$userId]);
        $buyerBalance = $stmt->fetchColumn();
        $db->prepare("INSERT INTO balance_history (user_id, change_amount, balance_after, reason, meta, created_at) VALUES (:uid, :chg, :bal, :reason, :meta, NOW())")
           ->execute([':uid'=>$userId, ':chg'=>$net, ':bal'=>$buyerBalance, ':reason'=>'sale_net', ':meta'=>json_encode(['sale_id'=>$saleId])] );

        $db->commit();

        respond(true, "Sale recorded", ['sale_id'=>$saleId, 'order_id'=>$orderId, 'amount'=>$amount, 'payouts'=>$payouts]);
    } catch (Exception $e) {
        $db->rollBack();
        respond(false, "Sale failed: " . $e->getMessage());
    }
}


function distribute_commission($db, $saleId, $buyerId, $amount) {
    $rates = [1=>10,2=>5,3=>3,4=>2,5=>1];
    $results = [];
    $level = 1;

    $current = $buyerId;
    while ($level <= 5) {
      
        $stmt = $db->prepare("SELECT parent_id FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id'=>$current]);
        $parentId = $stmt->fetchColumn();
        if (!$parentId) break;

        $stmt = $db->prepare("SELECT id, name FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id'=>$parentId]);
        $parentRow = $stmt->fetch();
        if (!$parentRow) break;

        $percent = $rates[$level] ?? 0;
        if ($percent > 0) {
            $commissionAmount = round($amount * ($percent/100), 2);

         
            $db->prepare("INSERT INTO commissions (sale_id, user_id, from_user_id, level, percent, amount, created_at) VALUES (:s,:uid,:from,:lvl,:pct,:amt,NOW())")
                ->execute([':s'=>$saleId, ':uid'=>$parentRow['id'], ':from'=>$buyerId, ':lvl'=>$level, ':pct'=>$percent, ':amt'=>$commissionAmount]);

            $db->prepare("UPDATE users SET total_commission_earned = total_commission_earned + :amt, wallet_balance = wallet_balance + :amt WHERE id = :id")
                ->execute([':amt'=>$commissionAmount, ':id'=>$parentRow['id']]);

            $db->prepare("INSERT INTO commission_log (user_id, sale_id, level, percent, amount, created_at) VALUES (:uid, :s, :lvl, :pct, :amt, NOW())")
               ->execute([':uid'=>$parentRow['id'], ':s'=>$saleId, ':lvl'=>$level, ':pct'=>$percent, ':amt'=>$commissionAmount]);

          
            $stmt = $db->prepare("SELECT wallet_balance FROM users WHERE id = :id");
            $stmt->execute([':id'=>$parentRow['id']]);
            $balanceAfter = $stmt->fetchColumn();
            $db->prepare("INSERT INTO balance_history (user_id, change_amount, balance_after, reason, meta, created_at) VALUES (:uid, :chg, :bal, :reason, :meta, NOW())")
               ->execute([':uid'=>$parentRow['id'], ':chg'=>$commissionAmount, ':bal'=>$balanceAfter, ':reason'=>'commission', ':meta'=>json_encode(['sale_id'=>$saleId, 'level'=>$level])]);

            $results[] = ['user_id'=>$parentRow['id'], 'name'=>$parentRow['name'], 'level'=>$level, 'percent'=>$percent, 'amount'=>$commissionAmount];
        }

        $current = $parentRow['id'];
        $level++;
    }

    return $results;
}


function get_sales($db) {
    $q = trim($_POST['q'] ?? '');
    if ($q === '') {
        $stmt = $db->query("SELECT s.*, u.name AS buyer_name, COALESCE((SELECT SUM(amount) FROM commissions WHERE sale_id = s.id),0) AS total_commission FROM sales s JOIN users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 200");
        $rows = $stmt->fetchAll();
    } else {
        $stmt = $db->prepare("SELECT s.*, u.name AS buyer_name, COALESCE((SELECT SUM(amount) FROM commissions WHERE sale_id = s.id),0) AS total_commission FROM sales s JOIN users u ON u.id = s.user_id WHERE s.order_id LIKE :q OR u.name LIKE :q ORDER BY s.id DESC");
        $stmt->execute([':q'=>"%$q%"]);
        $rows = $stmt->fetchAll();
    }

    
    foreach ($rows as &$r) {
        $r['total_commission'] = $r['total_commission'] ?? 0;
        $r['net_amount'] = round($r['amount'] - $r['total_commission'], 2);
    }
    respond(true, "OK", $rows);
}


function get_sale_payouts($db) {
    $saleId = intval($_POST['sale_id'] ?? 0);
    if ($saleId <= 0) respond(false, "Invalid sale id");
    $stmt = $db->prepare("SELECT c.level, c.percent, c.amount, u.name AS name FROM commissions c JOIN users u ON u.id = c.user_id WHERE c.sale_id = :id ORDER BY c.level ASC");
    $stmt->execute([':id'=>$saleId]);
    $rows = $stmt->fetchAll();
    respond(true, "OK", $rows);
}


function bulk_create_users($db) {
    $count = intval($_POST['count'] ?? 0);
    if ($count < 1 || $count > 100) respond(false, "Count must be 1-100");

    try {
        $db->beginTransaction();

        $last = $db->query("SELECT id FROM users ORDER BY id DESC LIMIT 1")->fetchColumn();
        $lastId = $last ? intval($last) : 0;
        $prevInserted = null;

        for ($i = 1; $i <= $count; $i++) {
            $num = $lastId + $i;
            $name = "user{$num}";
            $email = "user{$num}@gmail.com";
            $pass = "user{$num}";
            $hash = password_hash($pass, PASSWORD_DEFAULT);

            $parent = $prevInserted ? $prevInserted : ($lastId ? $lastId : null);

            $stmt = $db->prepare("INSERT INTO users (name, email, password_hash, parent_id, total_sales, total_commission_distributed, total_commission_earned, wallet_balance, created_at) VALUES (:n,:e,:p,:par,0,0,0,0,NOW())");
            $stmt->execute([':n'=>$name, ':e'=>$email, ':p'=>$hash, ':par'=>$parent]);

            $prevInserted = $db->lastInsertId();
        }

        $db->commit();
        respond(true, "Bulk users created ($count)");
    } catch (Exception $e) {
        $db->rollBack();
        respond(false, "Bulk failed: " . $e->getMessage());
    }
}


function delete_user($db) {
    $id = intval($_POST['user_id'] ?? 0);
    if ($id <= 0) respond(false, "Invalid user id");
    try {
        $db->beginTransaction();
        $db->prepare("DELETE FROM commissions WHERE user_id = :id OR from_user_id = :id")->execute([':id'=>$id]);
        $db->prepare("DELETE FROM sales WHERE user_id = :id")->execute([':id'=>$id]);
        $db->prepare("DELETE FROM commission_log WHERE user_id = :id")->execute([':id'=>$id]);
        $db->prepare("DELETE FROM balance_history WHERE user_id = :id")->execute([':id'=>$id]);
        $db->prepare("DELETE FROM users WHERE id = :id")->execute([':id'=>$id]);
        $db->commit();
        respond(true, "User deleted");
    } catch (Exception $e) {
        $db->rollBack();
        respond(false, "Delete failed: " . $e->getMessage());
    }
}

function clear_database($db) {
    try {
       
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedHere = true;
        } else {
            $startedHere = false;
        }

       
        $db->exec("SET FOREIGN_KEY_CHECKS = 0");

        
        $db->exec("TRUNCATE TABLE commission_log");
        $db->exec("TRUNCATE TABLE commissions");
        $db->exec("TRUNCATE TABLE sales");
        $db->exec("TRUNCATE TABLE balance_history");
        $db->exec("TRUNCATE TABLE users");

        $db->exec("SET FOREIGN_KEY_CHECKS = 1");

        if ($startedHere && $db->inTransaction()) {
            $db->commit();
        }

        respond(true, "Database cleared successfully");
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            try { $db->rollBack(); } catch (Exception $inner) {
            }
        }

        try { $db->exec("SET FOREIGN_KEY_CHECKS = 1"); } catch (Exception $ignore) {}

        respond(false, "Clear failed: " . $e->getMessage());
    }
}


function get_commission_log($db) {
    $stmt = $db->query("SELECT cl.*, u.name AS receiver_name, f.name AS from_user_name FROM commission_log cl LEFT JOIN users u ON u.id = cl.user_id LEFT JOIN users f ON f.id = (SELECT from_user_id FROM commissions WHERE sale_id = cl.sale_id LIMIT 1) ORDER BY cl.id DESC LIMIT 500");
    $rows = $stmt->fetchAll();
    respond(true, "OK", $rows);
}
