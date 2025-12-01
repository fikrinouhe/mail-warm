<div class="content-wrapper">
    <div class="toolbar">
        <a href="<?= BASE_URL ?>add-inbox" class="btn btn-primary">Add Inbox</a>
    </div>
    <div class="inbox-list">
        <?php if (empty($inboxes)): ?>
            <div class="card empty-state">
                <p>No inboxes found. Add your first one!</p>
            </div>
        <?php else: ?>
            <?php foreach ($inboxes as $inbox): ?>
                <div class="inbox-card">
                    <div class="inbox-card-header">
                        <span class="status <?= $inbox['is_active'] ? 'status-active' : 'status-paused' ?>"><?= $inbox['is_active'] ? 'Active' : 'Paused' ?></span>
                    </div>
                    <div class="inbox-card-body">
                        <h3 class="inbox-email"><?= htmlspecialchars($inbox['email_address']) ?></h3>
                    </div>
                    <div class="inbox-card-footer">
                        <button class="btn btn-sm btn-toggle-status" data-inbox-id="<?= $inbox['id'] ?>" data-status="<?= $inbox['is_active'] ? '1' : '0' ?>">
                            <?= $inbox['is_active'] ? 'Pause' : 'Resume' ?>
                        </button>
                        <button class="btn btn-sm settings-btn" data-inbox-id="<?= $inbox['id'] ?>"><i class="fas fa-cog"></i> Setting</button>
                        <button class="btn btn-icon btn-danger delete-btn" data-inbox-id="<?= $inbox['id'] ?>"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>



<div id="delete-confirm-modal" class="modal" style="display: none;">
    <div class="modal-content">
        <span class="close-btn delete-close-btn">&times;</span>
        <h2>Confirm Deletion</h2>
        <p>Are you sure you want to delete this inbox? This action cannot be undone.</p>
        <div class="form-actions" style="justify-content: space-between;">
            <button class="btn btn-secondary delete-cancel-btn">Cancel</button>
            <button class="btn btn-danger" id="confirm-delete-btn" data-inbox-id="">Delete Inbox</button>
        </div>
    </div>
</div>