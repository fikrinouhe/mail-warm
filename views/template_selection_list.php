<?php
// Expects $templates (all templates for user) and $selectedTemplateIds (array of IDs for current inbox)
if (empty($templates)) {
    echo '<p class="text-muted">You have not created any templates yet. Please create one in the Templates section.</p>';
    return;
}
?>
<div class="template-card-grid">
    <?php foreach ($templates as $template): ?>
        <?php
        $isChecked = in_array($template['id'], $selectedTemplateIds);
        $templateId = htmlspecialchars($template['id']);
        $templateName = htmlspecialchars($template['name']);
        $templateSubject = htmlspecialchars($template['subject']);
        ?>
        <label for="template_<?= $templateId ?>" class="template-selection-card <?= $isChecked ? 'selected' : '' ?>">
            <input type="checkbox" id="template_<?= $templateId ?>" value="<?= $templateId ?>" <?= $isChecked ? 'checked' : '' ?> style="display: none;">
            <div class="card-content">
                <div class="card-header">
                    <i class="fas fa-envelope-open-text"></i>
                    <strong><?= $templateName ?></strong>
                </div>
                <p class="card-subject"><?= $templateSubject ?></p>
            </div>
            <i class="fas fa-check-circle selection-indicator"></i>
        </label>
    <?php endforeach; ?>
</div>

<style>
.template-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 15px;
    max-height: 400px;
    overflow-y: auto;
    padding: 10px;
}

.template-selection-card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 15px;
    border: 2px solid var(--color-border);
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
    background-color: var(--color-surface);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.template-selection-card:hover {
    border-color: var(--color-primary-light);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
}

.template-selection-card.selected {
    border-color: var(--color-primary);
    background-color: rgba(144, 88, 239, 0.05); /* Light primary tint */
    box-shadow: 0 0 10px rgba(144, 88, 239, 0.3);
}

.dark-mode .template-selection-card.selected {
    background-color: rgba(144, 88, 239, 0.15);
}

.card-header {
    display: flex;
    align-items: center;
    margin-bottom: 5px;
    color: var(--color-text-primary);
}

.card-header i {
    color: var(--color-primary);
    margin-right: 8px;
}

.card-subject {
    font-size: 0.9em;
    color: var(--color-text-secondary);
    margin: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    padding-left: 28px; /* Align with text after icon */
}

.selection-indicator {
    position: absolute;
    top: 5px;
    right: 5px;
    color: var(--color-primary);
    font-size: 1.2em;
    display: none;
}

.template-selection-card.selected .selection-indicator {
    display: block;
}
</style>