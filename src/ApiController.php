<?php

namespace App;

use App\Models\Inbox;

class ApiController {
    public function getInboxSettings($request) {
        $inbox = new Inbox();
        $inboxSettings = $inbox->getInboxById($request->id, $_SESSION['user_id']);
        header('Content-Type: application/json');
        echo json_encode($inboxSettings);
    }

    public function saveInboxSettings($request) {
        $inbox = new Inbox();
        $result = $inbox->updateInboxSettings($request->id, $_SESSION['user_id'], $_POST);
        header('Content-Type: application/json');
        echo json_encode($result);
    }

    public function toggleInboxStatus($request) {
        $inbox = new Inbox();
        $result = $inbox->toggleInboxStatus($request->id, $_SESSION['user_id']);
        header('Content-Type: application/json');
        echo json_encode($result);
    }

    public function deleteInbox($request) {
        $inbox = new Inbox();
        $result = $inbox->deleteInbox($request->id, $_SESSION['user_id']);
        header('Content-Type: application/json');
        echo json_encode($result);
    }
}
