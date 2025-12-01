<div id="add-inbox-form-container">
<div class="content-wrapper">
    <div class="connection-type-selector">
        <div class="connection-type-card active" data-type="gmail" id="gmail-btn">
            <img src="<?= BASE_URL ?>assets/images/gmail.png" alt="Gmail Inbox" class="connection-icon">
            <h4>Gmail Inbox</h4>
            <p>Connect using Google's secure OAuth flow.</p>
        </div>
        <div class="connection-type-card" data-type="custom" id="custom-btn">
            <img src="<?= BASE_URL ?>assets/images/custom.png" alt="Custom SMTP" class="connection-icon">
            <h4>Custom SMTP & IMAP</h4>
            <p>Use your own SMTP/IMAP credentials.</p>
        </div>
    </div>

    <!-- Gmail Form -->
    <form id="gmail-form" action="<?= BASE_URL ?>inboxes" method="POST" style="display: block;">
        <input type="hidden" name="provider" value="gmail">
        <div class="card">
            <h3>Inbox Connection</h3>
            <div class="form-group">
                <label for="from_name_gmail">From Name</label>
                <input type="text" id="from_name_gmail" name="from_name_gmail" class="form-control" required>
            </div>
            <div class="form-group">
                <label for="from_email_gmail">Email Address</label>
                <input type="email" id="from_email_gmail" name="from_email_gmail" class="form-control" required placeholder="you@example.com">
            </div>
            <div class="form-group">
                <label for="password_gmail">App Password</label>
                <input type="password" id="password_gmail" name="password_gmail" class="form-control" required>
                <small class="form-text text-muted">You must enable 2FA (<a href="https://myaccount.google.com/security/signinoptions/two-step-verification" target="_blank">Enable 2FA</a>) and use an App Password. <a href="https://myaccount.google.com/apppasswords" target="_blank">Get App Password</a></small>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="submit_gmail" class="btn btn-primary">Connect Inbox</button>
        </div>
    </form>

    <!-- Custom SMTP & IMAP Form -->
    <form id="custom-form" action="<?= BASE_URL ?>inboxes" method="POST" style="display: none;">
        <input type="hidden" name="provider" value="custom">
        <div class="card">
            <h3>Sender Info</h3>
            <div class="form-group">
                <label for="from_name_custom">From Name</label>
                <input type="text" id="from_name_custom" name="from_name_custom" class="form-control" required>
            </div>
            <div class="form-group">
                <label for="from_email_custom">From Email Address</label>
                <input type="email" id="from_email_custom" name="from_email_custom" class="form-control" placeholder="you@example.com">
            </div>
        </div>

        <div class="card">
            <h3>SMTP Configuration (for sending mail)</h3>
            <div class="form-group">
                <label for="smtp_username_custom">SMTP Username</label>
                <input type="text" id="smtp_username_custom" name="smtp_username_custom" class="form-control" placeholder="Optional: Defaults to From Email">
            </div>
            <div class="form-group">
                <label for="smtp_password_custom">SMTP Password</label>
                <input type="password" id="smtp_password_custom" name="smtp_password_custom" class="form-control">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="smtp_host_custom">SMTP Host</label>
                    <input type="text" id="smtp_host_custom" name="smtp_host_custom" class="form-control" placeholder="smtp.example.com">
                </div>
                <div class="form-group">
                    <label for="smtp_port_custom">SMTP Port</label>
                    <input type="number" id="smtp_port_custom" name="smtp_port_custom" class="form-control" value="465">
                </div>
                <div class="form-group">
                    <label for="smtp_security_custom">Security</label>
                    <select id="smtp_security_custom" name="smtp_security_custom" class="form-control">
                        <option value="ssl">SSL</option>
                        <option value="tls">TLS</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="card">
            <h3>IMAP Configuration (for receiving mail)</h3>
            <div class="form-group">
                <label for="imap_username_custom">IMAP Username</label>
                <input type="text" id="imap_username_custom" name="imap_username_custom" class="form-control" placeholder="Optional: Defaults to From Email">
            </div>
            <div class="form-group">
                <label for="imap_password_custom">IMAP Password</label>
                <input type="password" id="imap_password_custom" name="imap_password_custom" class="form-control">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="imap_host_custom">IMAP Host</label>
                    <input type="text" id="imap_host_custom" name="imap_host_custom" class="form-control" placeholder="imap.example.com">
                </div>
                <div class="form-group">
                    <label for="imap_port_custom">IMAP Port</label>
                    <input type="number" id="imap_port_custom" name="imap_port_custom" class="form-control" value="993">
                </div>
                <div class="form-group">
                    <label for="imap_security_custom">Security</label>
                    <select id="imap_security_custom" name="imap_security_custom" class="form-control">
                        <option value="ssl">SSL</option>
                        <option value="tls">TLS</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="submit_custom" class="btn btn-primary">Connect Inbox</button>
        </div>
    </form>
</div>
</div>
