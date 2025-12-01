<div class="content-wrapper">
    <div class="logo-container">
        <img src="<?= BASE_URL ?>assets/images/logo.png" alt="Mail Warm Logo" class="logo">
    </div>
    <div class="card">
        <form action="<?= BASE_URL ?>signup" method="POST" id="signup-form">
            <h3>Create an Account</h3>
            <p class="subtext">Please fill in the information below to create an account.</p>
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" required>
            </div>
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="form-group">
                <label for="retype_password">Retype Password *</label>
                <input type="password" id="retype_password" name="retype_password" required>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Sign Up</button>
                <a href="<?= BASE_URL ?>login" class="btn btn-secondary">Have an account? Login</a>
            </div>
        </form>
    </div>
</div>