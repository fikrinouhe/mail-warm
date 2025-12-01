<?php if (empty($templates)): ?>
    <div class="card empty-state">
        <p>No templates found. Add your first one!</p>
    </div>
<?php else: ?>
    <?php foreach ($templates as $template): ?>
        <div class="template-card">
            <div class="template-card-header">
                <h3 class="template-name"><?= htmlspecialchars($template['name']) ?></h3>
            </div>
            <div class="template-card-body">
                <p class="template-subject">Subject: <?= htmlspecialchars($template['subject']) ?></p>
            </div>
            <div class="template-card-footer">
                <button class="btn btn-sm edit-template-btn" data-template-id="<?= $template['id'] ?>"><i class="fas fa-edit"></i> Edit</button>
                <button class="btn btn-icon btn-danger delete-btn" data-template-id="<?= $template['id'] ?>"><i class="fas fa-trash"></i></button>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>