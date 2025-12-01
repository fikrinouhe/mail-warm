<?php

use App\HomeController;
use App\InboxController;
use App\ApiController;

$klein->respond('GET', '/', [new HomeController(), 'index']);
$klein->respond('GET', '/inboxes', [new InboxController(), 'index']);
$klein->respond('GET', '/inboxes/add', [new InboxController(), 'add']);
$klein->respond('POST', '/inboxes', [new InboxController(), 'save']);

$klein->respond('GET', '/api/inboxes/[:id]/settings', [new ApiController(), 'getInboxSettings']);
$klein->respond('POST', '/api/inboxes/[:id]/settings', [new ApiController(), 'saveInboxSettings']);
$klein->respond('POST', '/api/inboxes/[:id]/toggle', [new ApiController(), 'toggleInboxStatus']);
$klein->respond('DELETE', '/api/inboxes/[:id]', [new ApiController(), 'deleteInbox']);
