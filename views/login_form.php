<div class="content-wrapper">
    <div class="logo-container">
        <img src="<?= BASE_URL ?>assets/images/logo.png" alt="Mail Warm Logo" class="logo">
    </div>
    <div class="card">
        <form action="<?= BASE_URL ?>login" method="POST" id="login-form">
            <h3>Login</h3>
            <p class="subtext">Please fill in your credentials to login.</p>
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" required>
            </div>
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Login</button>
                <a href="<?= BASE_URL ?>signup" class="btn btn-secondary">No account? Register</a>
            </div>
        </form>
    </div>
</div>