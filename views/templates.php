<div class="content-wrapper">
    <div class="toolbar">
        <button id="add-template-btn" class="btn btn-primary">Add Template</button>
    </div>
    <div class="template-list" id="template-list-container">
        <?php include 'views/templates_list.php'; ?>
    </div>
</div>

<!-- Template Modal Structure -->
<div id="template-modal" class="modal" style="display: none;">
    <div class="modal-content">
        <span class="close-btn template-close-btn">&times;</span>
        <h2>Add New Template</h2>
        
        <form id="template-form" method="POST">
            <input type="hidden" id="template_id" name="id">
            <div class="form-group">
                <label for="load_template">Load Existing Template:</label>
                <select id="load_template" name="load_template" class="form-control">
                    <option value="">-- Select a Template --</option>
                    <?php include 'views/template_options.php'; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="template_name">Template Name:</label>
                <input type="text" id="template_name" name="name" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="template_subject">Subject:</label>
                <input type="text" id="template_subject" name="subject" class="form-control" required>
            </div>

            <div class="form-group">
                <label for="template_content">Email Content:</label>
                <textarea id="template_content" name="content" class="form-control" rows="10" required></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Template</button>
            </div>
        </form>
    </div>
</div>

<div id="delete-confirm-modal-template" class="modal" style="display: none;">
    <div class="modal-content">
        <span class="close-btn delete-close-btn">&times;</span>
        <h2>Confirm Deletion</h2>
        <p>Are you sure you want to delete this template? This action cannot be undone.</p>
        <div class="form-actions">
            <button class="btn btn-secondary delete-cancel-btn">Cancel</button>
            <button class="btn btn-danger" id="confirm-delete-template-btn" data-template-id="">Delete Template</button>
        </div>
    </div>
</div>