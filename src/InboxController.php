<?php

namespace App;

use App\Models\Inbox;

class InboxController {
    public function index() {
        $inbox = new Inbox();
        $inboxes = $inbox->getAllInboxes($_SESSION['user_id']);
        require_once __DIR__ . '/../views/inboxes_list.php';
    }

    public function add() {
        require_once __DIR__ . '/../views/add_inbox_form.php';
    }

    public function save() {
        $inbox = new Inbox();
        $inbox->addInbox($_POST, $_SESSION['user_id']);
        header('Location: /inboxes');
    }
}
