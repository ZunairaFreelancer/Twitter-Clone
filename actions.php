<?php
require 'db.php';

if (!isLoggedIn()) {
    echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Post Tweet
    if ($action === 'post_tweet') {
        $content = trim($_POST['content']);
        if (!empty($content)) {
            $stmt = $pdo->prepare("INSERT INTO tweets (user_id, content) VALUES (?, ?)");
            $stmt->execute([$user_id, $content]);
            redirect('index.php');
        }
    }

    // Delete Tweet
    if ($action === 'delete_tweet') {
        $tweet_id = $_POST['tweet_id'];
        $stmt = $pdo->prepare("DELETE FROM tweets WHERE id = ? AND user_id = ?");
        $stmt->execute([$tweet_id, $user_id]);
        redirect($_SERVER['HTTP_REFERER']);
    }

    // Toggle Like (AJAX)
    if ($action === 'toggle_like') {
        $tweet_id = $_POST['tweet_id'];
        $stmt = $pdo->prepare("SELECT * FROM likes WHERE user_id = ? AND tweet_id = ?");
        $stmt->execute([$user_id, $tweet_id]);

        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->prepare("DELETE FROM likes WHERE user_id = ? AND tweet_id = ?");
            $stmt->execute([$user_id, $tweet_id]);
            echo json_encode(['status' => 'unliked']);
        } else {
            $stmt = $pdo->prepare("INSERT INTO likes (user_id, tweet_id) VALUES (?, ?)");
            $stmt->execute([$user_id, $tweet_id]);
            echo json_encode(['status' => 'liked']);
        }
        exit;
    }

    // Toggle Follow (Used for forms)
    if ($action === 'toggle_follow') {
        $following_id = $_POST['following_id'];

        if ($following_id == $user_id) {
            if (isset($_POST['ajax'])) {
                echo json_encode(['status' => 'error', 'message' => 'Cannot follow self']);
                exit;
            }
            redirect($_SERVER['HTTP_REFERER']);
        }

        $stmt = $pdo->prepare("SELECT * FROM follows WHERE follower_id = ? AND following_id = ?");
        $stmt->execute([$user_id, $following_id]);

        if ($stmt->rowCount() > 0) {
            $stmt = $pdo->prepare("DELETE FROM follows WHERE follower_id = ? AND following_id = ?");
            $stmt->execute([$user_id, $following_id]);
            $status = 'unfollowed';
        } else {
            $stmt = $pdo->prepare("INSERT INTO follows (follower_id, following_id) VALUES (?, ?)");
            $stmt->execute([$user_id, $following_id]);
            $status = 'followed';
        }

        if (isset($_POST['ajax'])) {
            echo json_encode(['status' => $status]);
            exit;
        }
        redirect($_SERVER['HTTP_REFERER']);
    }

    // Update Profile (Info & Images)
    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name']);
        $bio = trim($_POST['bio']);

        // Handle Profile Pic
        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == 0) {
            $target_dir = "uploads/";
            if (!file_exists($target_dir))
                mkdir($target_dir, 0777, true);
            $filename = uniqid() . "_" . basename($_FILES["profile_pic"]["name"]);
            $target_file = $target_dir . $filename;
            if (move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $target_file)) {
                $stmt = $pdo->prepare("UPDATE users SET profile_pic = ? WHERE id = ?");
                $stmt->execute([$target_file, $user_id]);
            }
        }

        // Handle Cover Pic
        if (isset($_FILES['cover_pic']) && $_FILES['cover_pic']['error'] == 0) {
            $target_dir = "uploads/";
            if (!file_exists($target_dir))
                mkdir($target_dir, 0777, true);
            $filename = uniqid() . "_cover_" . basename($_FILES["cover_pic"]["name"]);
            $target_file = $target_dir . $filename;
            if (move_uploaded_file($_FILES["cover_pic"]["tmp_name"], $target_file)) {
                $stmt = $pdo->prepare("UPDATE users SET cover_pic = ? WHERE id = ?");
                $stmt->execute([$target_file, $user_id]);
            }
        }

        $stmt = $pdo->prepare("UPDATE users SET full_name = ?, bio = ? WHERE id = ?");
        $stmt->execute([$full_name, $bio, $user_id]);

        $_SESSION['full_name'] = $full_name;
        redirect('profile.php?id=' . $user_id);
    }

    // Send Message (AJAX)
    if ($action === 'send_message') {
        $receiver_id = $_POST['receiver_id'];
        $content = trim($_POST['content']);

        if (!empty($content)) {
            $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, content) VALUES (?, ?, ?)");
            $stmt->execute([$user_id, $receiver_id, $content]);
            echo json_encode(['status' => 'sent', 'time' => date('H:i')]);
        } else {
            echo json_encode(['status' => 'empty']);
        }
        exit;
    }
}

// GET ACTIONS (AJAX primarily)

if ($action === 'fetch_messages') {
    $chat_user_id = $_GET['chat_user_id'];
    $last_id = $_GET['last_id'] ?? 0;

    // Mark messages as read
    $stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?");
    $stmt->execute([$chat_user_id, $user_id]);

    // Fetch messages
    $stmt = $pdo->prepare("
        SELECT * FROM messages 
        WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
        AND id > ?
        ORDER BY created_at ASC
    ");
    $stmt->execute([$user_id, $chat_user_id, $chat_user_id, $user_id, $last_id]);
    $messages = $stmt->fetchAll();

    echo json_encode(['messages' => $messages]);
    exit;
}

if ($action === 'search_users') {
    $query = $_GET['q'] ?? '';
    $query = "%$query%";
    $stmt = $pdo->prepare("SELECT id, username, full_name, profile_pic FROM users WHERE username LIKE ? OR full_name LIKE ? LIMIT 10");
    $stmt->execute([$query, $query]);
    $users = $stmt->fetchAll();
    echo json_encode($users);
    exit;
}

?>
