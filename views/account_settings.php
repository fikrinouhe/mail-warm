<div class="content-wrapper">
    <div class="card account-settings-card">
        <div id="email-update-message" class="alert hidden"></div>
        <div class="form-group">
            <h3>Email Address</h3>
            <div class="input-group" id="email-display">
                <input type="email" id="current-email-display" class="form-control" value="<?= htmlspecialchars($loggedInUser['email']) ?>" disabled>
                <button type="button" id="edit-email-btn" class="btn btn-secondary">Edit</button>
            </div>
            <form id="change-email-form" class="hidden">
                <div class="input-group">
                    <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($loggedInUser['email']) ?>">
                    <button type="submit" name="change_email" class="btn btn-secondary btn-sm">Change Email</button>
                </div>
                <input type="hidden" name="action" value="update_email_ajax">
            </form>
        </div>
        <form id="change-password-form" action="<?= BASE_URL ?>change-password-ajax" method="POST">
            <h3>Change Password</h3>
            <div class="form-group">
                <label for="current_password">Current Password</label>
                <input type="password" id="current_password" name="current_password" class="form-control" required>
            </div>
            <div class="form-group">
                <label for="new_password">New Password</label>
                <input type="password" id="new_password" name="new_password" class="form-control" required>
            </div>
            <div class="form-group">
                <label for="retype_new_password">Retype New Password</label>
                <input type="password" id="retype_new_password" name="retype_new_password" class="form-control" required>
            </div>
            <div class="form-actions">
                <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
            </div>
        </form>
    </div>
</div>