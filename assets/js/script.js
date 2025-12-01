document.addEventListener('DOMContentLoaded', () => {

    // Variable to track the button being edited
    let currentEditingButton = null;

    const resetEditingButtonState = () => {
        if (currentEditingButton) {
            currentEditingButton.innerHTML = currentEditingButton.dataset.originalText;
            currentEditingButton.disabled = false;
            currentEditingButton.classList.remove('btn-editing');
            currentEditingButton = null;
        }
    };

    const themeToggle = document.querySelector('.theme-toggle');
    const body = document.body;

    const setFieldsDisabledState = (container, disabled) => {
        if (!container) return;
        const elements = container.querySelectorAll('input, select, textarea, button');
        elements.forEach(element => {
            // Do not disable hidden inputs, as they are needed for the 'provider' value
            if (element.type !== 'hidden') {
                element.disabled = disabled;
            }
        });
    };

    const toggleConnectionFields = (type) => {
        const isCustom = type === 'custom';

        // Logic for Add Inbox Page (Forms)
        const gmailForm = document.getElementById('gmail-form');
        const customForm = document.getElementById('custom-form');

        if (gmailForm && customForm) {
            gmailForm.style.display = isCustom ? 'none' : 'block';
            setFieldsDisabledState(gmailForm, isCustom);
            
            customForm.style.display = isCustom ? 'block' : 'none';
            setFieldsDisabledState(customForm, !isCustom);
        }

        // Logic for Settings Modal (Divs)
        const gmailSettingsFields = document.getElementById('gmail-connection-fields');
        const customSettingsFields = document.getElementById('custom-connection-fields');

        if (gmailSettingsFields && customSettingsFields) {
            gmailSettingsFields.style.display = isCustom ? 'none' : 'block';
            setFieldsDisabledState(gmailSettingsFields, isCustom);

            customSettingsFields.style.display = isCustom ? 'block' : 'none';
            setFieldsDisabledState(customSettingsFields, !isCustom);
        }
    };

    const refreshInboxList = async () => {
        try {
            const inboxListResponse = await fetch(BASE_URL + 'fetch-inboxes-list');
            const inboxListHtml = await inboxListResponse.text();
            const inboxListContainer = document.querySelector('#inbox-list-container');
            if (inboxListContainer) {
                inboxListContainer.innerHTML = inboxListHtml;
            }
        } catch (listError) {
            console.error('Error refreshing inbox list:', listError);
        }
    };

    const refreshTemplatesList = async () => {
        try {
            const templateListResponse = await fetch(BASE_URL + 'fetch-templates-list');
            const templateListHtml = await templateListResponse.text();
            const templateListContainer = document.querySelector('#template-list-container');
            if (templateListContainer) {
                templateListContainer.innerHTML = templateListHtml;
            }
        } catch (listError) {
            console.error('Error refreshing template list:', listError);
        }
    };

    const refreshTemplateOptions = async () => {
        try {
            const optionsResponse = await fetch(BASE_URL + 'fetch-template-options');
            const optionsHtml = await optionsResponse.text();
            const loadTemplateSelect = document.getElementById('load_template');
            
            if (loadTemplateSelect) {
                // Preserve the default option, replace the rest
                const defaultOption = loadTemplateSelect.querySelector('option[value=""]');
                loadTemplateSelect.innerHTML = '';
                if (defaultOption) {
                    loadTemplateSelect.appendChild(defaultOption);
                } else {
                    // Fallback if default option was somehow removed
                    loadTemplateSelect.innerHTML = '<option value="">-- Select a Template --</option>';
                }
                loadTemplateSelect.insertAdjacentHTML('beforeend', optionsHtml);
            }
        } catch (optionsError) {
            console.error('Error refreshing template options:', optionsError);
        }
    };

    const updateSelectedTemplateIds = () => {
        const selectedIds = [];
        document.querySelectorAll('#template-selection-list input[type="checkbox"]:checked').forEach(checkbox => {
            selectedIds.push(checkbox.value);
        });
        document.getElementById('selected_template_ids').value = selectedIds.join(',');
    };

    const loadTemplateSelectionList = async () => {
        const listContainer = document.getElementById('template-selection-list');
        const inboxId = document.getElementById('inbox_id').value;
        if (!listContainer || !inboxId) return;

        listContainer.innerHTML = '<p>Loading templates...</p>';

        try {
            const response = await fetch(`${BASE_URL}index.php?page=fetch-template-selection-list&inbox_id=${inboxId}`);
            const html = await response.text();
            listContainer.innerHTML = html;
            
            // Attach event listener to update hidden field on checkbox change
            listContainer.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
                checkbox.addEventListener('change', (e) => {
                    const label = e.target.closest('.template-selection-card');
                    if (e.target.checked) {
                        label.classList.add('selected');
                    } else {
                        label.classList.remove('selected');
                    }
                    updateSelectedTemplateIds();
                });
            });
            
            // Initial update of the hidden field
            updateSelectedTemplateIds();

        } catch (error) {
            listContainer.innerHTML = '<p class="text-danger">Error loading templates.</p>';
            console.error('Error loading template selection list:', error);
        }
    };

    const showNotification = (message, type) => {
        const container = document.getElementById('notification-container');
        const notification = document.createElement('div');
        notification.classList.add('notification', type);
        notification.textContent = message;
        container.appendChild(notification);

        setTimeout(() => {
            notification.classList.add('show');
        }, 100);

        setTimeout(() => {
            notification.classList.remove('show');
            setTimeout(() => {
                container.removeChild(notification);
            }, 300);
        }, 5000);
    };

    const setTheme = (theme) => {
        if (theme === 'dark') {
            body.classList.add('dark-mode');
            if (themeToggle) {
                themeToggle.classList.remove('fa-sun');
                themeToggle.classList.add('fa-moon');
            }
            localStorage.setItem('theme', 'dark');
        } else {
            body.classList.remove('dark-mode');
            if (themeToggle) {
                themeToggle.classList.remove('fa-moon');
                themeToggle.classList.add('fa-sun');
            }
            localStorage.setItem('theme', 'light');
        }
    };

    const savedTheme = localStorage.getItem('theme');
    if (savedTheme) {
        setTheme(savedTheme);
    } else {
        setTheme('light');
    }

    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            if (body.classList.contains('dark-mode')) {
                setTheme('light');
            } else {
                setTheme('dark');
            }
        });
    }

    const gmailBtn = document.getElementById('gmail-btn');
    const customBtn = document.getElementById('custom-btn');
    // Removed providerInput as it's no longer a single element with ID 'provider'
    // const providerInput = document.getElementById('provider'); 
    // if (!providerInput) { console.error("Error: Provider input element with ID 'provider' not found."); } else {

    const addInboxCards = document.querySelectorAll('.connection-type-selector .connection-type-card');

    if (addInboxCards.length > 0) { // Removed providerInput check here as it's handled above
        // Find the initially active card
        const activeCard = document.querySelector('.connection-type-selector .connection-type-card.active');
        let initialProvider = 'gmail'; // Default to gmail

        if (activeCard) {
            initialProvider = activeCard.dataset.type;
        }
        console.log('Initial provider determined:', initialProvider); // Log the determined provider

        // Call the function to show the correct forms
        toggleConnectionFields(initialProvider);

        addInboxCards.forEach(card => {
            card.addEventListener('click', () => {
                // Remove active class from all cards
                addInboxCards.forEach(c => c.classList.remove('active'));

                // Add active class to the clicked card
                card.classList.add('active');

                // Update the hidden input value (no longer needed as forms have their own hidden inputs)
                // const provider = card.dataset.type;
                // providerInput.value = provider;
                // console.log('Provider input value set on click:', providerInput.value); // Log value on click
                
                // Toggle visibility of forms
                toggleConnectionFields(card.dataset.type);
            });
        });
    }

    // Removed the old addInboxForm submit handler as we now have two separate forms
    // const addInboxForm = document.querySelector('form[action="/?page=add-inbox"]');
    // if (addInboxForm) {
    //     addInboxForm.addEventListener('submit', async (e) => {
    //         e.preventDefault();
    //         const formData = new FormData(addInboxForm);
    //         try {
    //             const response = await fetch(BASE_URL + 'index.php?page=add-inbox', {
    //                 method: 'POST',
    //                 headers: { 'X-Requested-With': 'XMLHttpRequest' },
    //                 body: formData
    //             });
    //             const result = await response.json();
    //             if (result.success) { window.location.href = BASE_URL + 'inboxes'; }
    //             else { showNotification(result.message, 'error'); }
    //         } catch (error) {
    //             console.error('AJAX Error:', error);
    //             showNotification('An unexpected error occurred during connection.', 'error');
    //         }
    //     });
    // }

    // New submit handlers for the two separate forms
    const gmailForm = document.getElementById('gmail-form');
    const customForm = document.getElementById('custom-form');

    if (gmailForm) {
        gmailForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const submitButton = e.target.querySelector('button[type="submit"]');
            const originalText = submitButton.textContent;

            submitButton.textContent = 'Adding...';
            submitButton.disabled = true;

            const formData = new FormData(gmailForm);
            let result = null;
            try {
                const response = await fetch(BASE_URL + 'index.php?page=add-inbox', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                });
                result = await response.json();
                if (result.success) { 
                    const successMessage = encodeURIComponent(result.message || 'Inbox added successfully!');
                    window.location.href = BASE_URL + 'inboxes?notification=' + successMessage + '&type=success'; 
                }
                else { showNotification(result.message, 'error'); }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred during connection.', 'error');
            } finally {
                if (!result || !result.success) {
                    submitButton.textContent = originalText;
                    submitButton.disabled = false;
                }
            }
        });
    }

    if (customForm) {
        customForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const submitButton = e.target.querySelector('button[type="submit"]');
            const originalText = submitButton.textContent;

            submitButton.textContent = 'Adding...';
            submitButton.disabled = true;

            const formData = new FormData(customForm);
            let result = null;
            try {
                const response = await fetch(BASE_URL + 'index.php?page=add-inbox', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                });
                result = await response.json();
                if (result.success) { 
                    const successMessage = encodeURIComponent(result.message || 'Inbox added successfully!');
                    window.location.href = BASE_URL + 'inboxes?notification=' + successMessage + '&type=success'; 
                }
                else { showNotification(result.message, 'error'); }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred during connection.', 'error');
            } finally {
                if (!result || !result.success) {
                    submitButton.textContent = originalText;
                    submitButton.disabled = false;
                }
            }
        });
    }
            
    // Template loading from select dropdown
    const loadTemplateSelect = document.getElementById('load_template');
    if (loadTemplateSelect) {
        loadTemplateSelect.addEventListener('change', async (event) => {
            const templateId = event.target.value;
            const templateForm = document.getElementById('template-form');

            if (!templateId) {
                // If '-- Select a Template --' is chosen, reset the form
                templateForm.reset();
                templateForm.dataset.mode = 'add';
                templateForm.dataset.templateId = '';
                document.getElementById('template_id').value = '';
                document.querySelector('#template-modal h2').textContent = 'Add New Template';
                document.querySelector('#template-form button[type="submit"]').textContent = 'Save Template';
                return;
            }

            // Fetch template data
            try {
                const response = await fetch(`${BASE_URL}index.php?page=fetch-template-data&id=${templateId}`);
                const result = await response.json();

                if (result.success) {
                    const template = result.template;
                    
                    // Populate form fields
                    document.getElementById('template_name').value = template.name;
                    document.getElementById('template_subject').value = template.subject;
                    document.getElementById('template_content').value = template.body;
                    
                    // Keep as new template (Clone Mode)
                    templateForm.dataset.mode = 'add';
                    templateForm.dataset.templateId = '';
                    document.getElementById('template_id').value = '';
                    document.querySelector('#template-modal h2').textContent = 'Add New Template';
                    document.querySelector('#template-form button[type="submit"]').textContent = 'Save Template';

                } else {
                    showNotification('Error: ' + result.message, 'error');
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred while fetching template data.', 'error');
            }
        });
    }


    // Dedicated handler for template form submission
    const templateForm = document.getElementById('template-form');
    if (templateForm) {
        templateForm.addEventListener('submit', async (event) => {
            event.preventDefault();

            const modal = document.getElementById('template-modal');
            const submitButton = event.target.querySelector('button[type="submit"]');
            const originalText = submitButton.textContent;

            submitButton.textContent = 'Saving...';
            submitButton.disabled = true;

            const formData = new FormData(event.target);

            try {
                const response = await fetch(`${BASE_URL}index.php?page=save-template`, {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    showNotification(result.message || 'Template saved successfully!', 'success');
                    modal.style.display = 'none';
                    resetEditingButtonState(); // Reset button state on successful save
                    refreshTemplatesList();
                    refreshTemplateOptions();
                } else {
                    showNotification(result.message || 'Failed to save template.', 'error');
                }

            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred.', 'error');
            } finally {
                submitButton.textContent = originalText;
                submitButton.disabled = false;
            }
        });
    }


    const modal = document.getElementById('settings-modal');
    const settingsBtns = document.querySelectorAll('.settings-btn');
    const closeBtn = document.querySelector('.close-btn');
    const settingsForm = document.getElementById('settings-form');


    // Tab functionality for settings modal
    window.openTab = (evt, tabName) => {
        let i, tabcontent, tablinks;
        tabcontent = document.getElementsByClassName("tab-content");
        for (i = 0; i < tabcontent.length; i++) {
            tabcontent[i].style.display = "none";
        }
        tablinks = document.getElementsByClassName("tab-link");
        for (i = 0; i < tablinks.length; i++) {
            tablinks[i].className = tablinks[i].className.replace(" active", "");
        }
        document.getElementById(tabName).style.display = "block";
        evt.currentTarget.className += " active";

        // Run validation when switching to the Sending Plan tab
        if (tabName === 'tab-temp-1') {
            validateReplyRate();
        } else if (tabName === 'tab-templates') {
            loadTemplateSelectionList();
        }
    };

    document.addEventListener('click', async (event) => {
        const settingsBtn = event.target.closest('.settings-btn');
        const toggleBtn = event.target.closest('.btn-toggle-status');
        const deleteBtn = event.target.closest('.delete-btn');
        const deleteCloseBtn = event.target.closest('.delete-close-btn');
        const deleteCancelBtn = event.target.closest('.delete-cancel-btn');
        const confirmDeleteBtn = event.target.closest('#confirm-delete-btn');
        const settingsCloseBtn = event.target.closest('#settings-modal .close-btn');
        const modalConnectionCard = event.target.closest('#tab-connection .connection-type-card');
        
        const addTemplateBtn = event.target.closest('#add-template-btn');
        const editTemplateBtn = event.target.closest('.edit-template-btn');
        const templateCloseBtn = event.target.closest('.template-close-btn');
        const templateModal = document.getElementById('template-modal');

        if (templateCloseBtn) {
            if (templateModal) templateModal.style.display = 'none';
            resetEditingButtonState(); // Reset button state when modal is closed
        } else if (addTemplateBtn) {
            if (templateModal) templateModal.style.display = 'block';
            // Reset form for new template
            const templateForm = document.getElementById('template-form');
            templateForm.reset();
            templateForm.dataset.mode = 'add';
            templateForm.dataset.templateId = '';
            document.getElementById('template_id').value = '';
            document.querySelector('#template-modal h2').textContent = 'Add New Template';
            document.querySelector('#template-form button[type="submit"]').textContent = 'Save Template';
            refreshTemplateOptions();
        } else if (editTemplateBtn) {
            // Set button state to 'editing'
            resetEditingButtonState(); // Ensure any previous button is reset
            editTemplateBtn.dataset.originalText = editTemplateBtn.innerHTML;
            editTemplateBtn.textContent = 'Editing...';
            editTemplateBtn.disabled = true;
            editTemplateBtn.classList.add('btn-editing');
            currentEditingButton = editTemplateBtn;

            const templateId = editTemplateBtn.dataset.templateId;
            const templateForm = document.getElementById('template-form');

            // Clear form and set to edit mode
            templateForm.reset();
            templateForm.dataset.mode = 'edit';
            templateForm.dataset.templateId = templateId;
            document.querySelector('#template-modal h2').textContent = 'Edit Template';
            document.querySelector('#template-form button[type="submit"]').textContent = 'Save Changes';

            // Fetch template data
            try {
                refreshTemplateOptions();
                const response = await fetch(`${BASE_URL}index.php?page=fetch-template-data&id=${templateId}`);
                const result = await response.json();

                if (result.success) {
                    const template = result.template;
                    document.getElementById('template_id').value = template.id;
                    document.getElementById('template_name').value = template.name;
                    document.getElementById('template_subject').value = template.subject;
                    document.getElementById('template_content').value = template.body;
                    
                    templateModal.style.display = 'block';
                    // Use a slight delay to ensure the modal is fully rendered before resetting the button state
                    setTimeout(resetEditingButtonState, 50); // Reset button state as requested by user
                } else {
                    showNotification('Error: ' + result.message, 'error');
                    resetEditingButtonState(); // Reset button state on failure to open modal
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred while fetching template data.', 'error');
                resetEditingButtonState(); // Reset button state on AJAX error
            }
        } else if (settingsCloseBtn) {
            const modal = document.getElementById('settings-modal');
            modal.style.display = 'none';
        } else if (settingsBtn) {
            const modal = document.getElementById('settings-modal');
            const settingsIcon = settingsBtn.querySelector('i, svg, span'); // Assuming icon is first child

            if (settingsIcon) {
                settingsIcon.classList.add('spin');
            }

            const inboxId = settingsBtn.dataset.inboxId;
            document.getElementById('inbox_identifier_display').value = inboxId;

            
            try {
                const response = await fetch(`${BASE_URL}ajax/get_inbox_settings.php?id=${inboxId}`);
                const result = await response.json();

                if (result.success) {
                    const inbox = result.inbox;
                    document.getElementById('inbox_id').value = inbox.id;
                    
                    // --- Connection Settings Population ---
                    // Populate both From Name fields
                    document.getElementById('from_name_gmail_settings').value = inbox.from_name;
                    document.getElementById('from_name_custom_settings').value = inbox.from_name;

                    document.getElementById('smtp_username').value = inbox.smtp_username;
                    document.getElementById('smtp_host').value = inbox.smtp_host;
                    document.getElementById('smtp_port').value = inbox.smtp_port;
                    document.getElementById('smtp_password').value = inbox.smtp_password;
                    document.getElementById('smtp_security').value = inbox.smtp_security;
                    document.getElementById('imap_username').value = inbox.imap_username;
                    document.getElementById('imap_host').value = inbox.imap_host;
                    document.getElementById('imap_port').value = inbox.imap_port;
                    document.getElementById('imap_password').value = inbox.imap_password;
                    document.getElementById('imap_security').value = inbox.imap_security;
                    
                    document.getElementById('email_address').value = inbox.email_address;
                    document.getElementById('email_address_gmail').value = inbox.email_address;

                    document.getElementById('gmail_password').value = inbox.smtp_password;

                    const connectionType = inbox.connection_type || 'gmail';
                    const cards = document.querySelectorAll('.connection-type-card');
                    const typeInput = document.getElementById('connection_type');

                    cards.forEach(card => {
                        card.classList.remove('active');
                        if (card.dataset.type === connectionType) {
                            card.classList.add('active');
                        }
                    });
                    typeInput.value = connectionType;
                    
                    toggleConnectionFields(connectionType);
                    // --- End Connection Settings Population ---

                    // --- Plan Settings Population ---
                    const planType = inbox.plan_type || 'progressive';
                    const replyRate = inbox.reply_rate_percentage;

                    // Set plan type and activate card
                    document.getElementById('plan_type').value = planType;
                    document.querySelectorAll('#tab-temp-1 .plan-type-card').forEach(card => {
                        if (card.dataset.type === planType) {
                            card.classList.add('active');
                        } else {
                            card.classList.remove('active');
                        }
                    });

                    // Populate progressive fields
                    document.getElementById('progressive_starting_baseline').value = inbox.starting_baseline || 2;
                    document.getElementById('progressive_increase_per_day').value = inbox.increase_per_day || 2;
                    document.getElementById('progressive_max_emails_per_day').value = inbox.max_emails_per_day || 75;
                    document.getElementById('progressive_reply_rate_percentage').value = replyRate || 30;

                    // Populate flat fields
                    document.getElementById('flat_max_emails_per_day').value = inbox.max_emails_per_day || 75;
                    document.getElementById('flat_reply_rate_percentage').value = replyRate || 30;

                    // Toggle plan form visibility
                    const progressivePlanForm = document.getElementById('progressive-plan-form');
                    const flatPlanForm = document.getElementById('flat-plan-form');
                    if (planType === 'progressive') {
                        progressivePlanForm.style.display = 'block';
                        flatPlanForm.style.display = 'none';
                    } else {
                        progressivePlanForm.style.display = 'none';
                        flatPlanForm.style.display = 'block';
                    }
                    // --- End Plan Settings Population ---

                    modal.style.display = 'block';
                    validateReplyRate(); // Initial validation call when modal opens
                    loadTemplateSelectionList(); // Pre-fetch templates

                } else {
                    showNotification('Error: ' + result.message, 'error');
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred while fetching settings.', 'error');
            } finally {
                if (settingsIcon) {
                    settingsIcon.classList.remove('spin');
                }
            }
        } else if (modalConnectionCard) {
            const connectionType = modalConnectionCard.dataset.type;
            const cards = document.querySelectorAll('#settings-modal .connection-type-card');
            const typeInput = document.getElementById('connection_type');

            cards.forEach(card => {
                card.classList.remove('active');
            });
            modalConnectionCard.classList.add('active');
            typeInput.value = connectionType;
            
            toggleConnectionFields(connectionType);
        } else if (toggleBtn) {

            const inboxId = toggleBtn.dataset.inboxId;
            const originalText = toggleBtn.textContent;
            const isPausing = originalText.trim() === 'Pause';
            let result = null;

            toggleBtn.textContent = isPausing ? 'Pausing...' : 'Resuming...';
            toggleBtn.disabled = true;

            const formData = new FormData();
            formData.append('inbox_id', inboxId);

            try {
                const response = await fetch(`${BASE_URL}index.php?page=toggle-inbox-status`, {
                    method: 'POST',
                    body: formData
                });

                result = await response.json();

                if (result.success) {
                    const statusElement = toggleBtn.closest('.inbox-card').querySelector('.status');
                    let message = '';
                    if (result.new_status === 1) {
                        toggleBtn.textContent = 'Pause';
                        statusElement.textContent = 'Active';
                        statusElement.classList.remove('status-paused');
                        statusElement.classList.add('status-active');
                        message = 'Inbox resumed successfully!';
                    } else {
                        toggleBtn.textContent = 'Resume';
                        statusElement.textContent = 'Paused';
                        statusElement.classList.remove('status-active');
                        statusElement.classList.add('status-paused');
                        message = 'Inbox paused successfully!';
                    }

                    showNotification(message, 'success');
                } else {
                    showNotification('Error: ' + result.message, 'error');
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred.', 'error');
            } finally {
                // Restore button text only if the request failed (result is null or success is false)
                if (!result || !result.success) {
                    toggleBtn.textContent = originalText;
                }
                toggleBtn.disabled = false;
            }
        } else if (deleteBtn) {
            const templateId = deleteBtn.dataset.templateId;
            const inboxId = deleteBtn.dataset.inboxId;

            if (templateId) {
                const deleteModal = document.getElementById('delete-confirm-modal-template');
                const confirmDeleteBtn = document.getElementById('confirm-delete-template-btn');
                confirmDeleteBtn.dataset.templateId = templateId;
                deleteModal.style.display = 'block';
            } else if (inboxId) {
                const deleteModal = document.getElementById('delete-confirm-modal');
                const confirmDeleteBtn = document.getElementById('confirm-delete-btn');
                confirmDeleteBtn.dataset.inboxId = inboxId;
                deleteModal.style.display = 'block';
            }
        } else if (deleteCloseBtn || deleteCancelBtn) {
            const modalToClose = (deleteCloseBtn || deleteCancelBtn).closest('.modal');
            if (modalToClose) {
                modalToClose.style.display = 'none';
            }
        } else if (confirmDeleteBtn) {
            const deleteModal = document.getElementById('delete-confirm-modal');
            const inboxId = confirmDeleteBtn.dataset.inboxId;
            
            const originalText = confirmDeleteBtn.textContent;
            confirmDeleteBtn.textContent = 'Deleting...';
            confirmDeleteBtn.disabled = true;

            try {
                const response = await fetch(`${BASE_URL}index.php?page=delete-inbox/${inboxId}`, {
                    method: 'POST',
                });

                const result = await response.json();

                if (result.success) {
                    showNotification(result.message, 'success');
                    deleteModal.style.display = 'none';
                    await refreshInboxList();
                } else {
                    showNotification(result.message, 'error');
                }

            } catch (error) {
                console.error('AJAX Delete Error:', error);
                showNotification('An unexpected error occurred during deletion.', 'error');
            } finally {
                confirmDeleteBtn.textContent = originalText;
                confirmDeleteBtn.disabled = false;
            }
        } else if (event.target.closest('#confirm-delete-template-btn')) {
            const confirmTemplateDeleteBtn = event.target.closest('#confirm-delete-template-btn');
            const deleteModal = document.getElementById('delete-confirm-modal-template');
            const templateId = confirmTemplateDeleteBtn.dataset.templateId;

            const originalText = confirmTemplateDeleteBtn.textContent;
            confirmTemplateDeleteBtn.textContent = 'Deleting...';
            confirmTemplateDeleteBtn.disabled = true;
            
            try {
                const response = await fetch(`${BASE_URL}index.php?page=delete-template/${templateId}`, {
                    method: 'POST',
                });

                const result = await response.json();

                if (result.success) {
                    showNotification(result.message, 'success');
                    deleteModal.style.display = 'none';
                    await refreshTemplatesList();
                    refreshTemplateOptions();
                } else {
                    showNotification(result.message, 'error');
                }

            } catch (error) {
                console.error('AJAX Delete Error:', error);
                showNotification('An unexpected error occurred during deletion.', 'error');
            } finally {
                confirmTemplateDeleteBtn.textContent = originalText;
                confirmTemplateDeleteBtn.disabled = false;
            }
        } else if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
        }
    });

    document.addEventListener('submit', async (event) => {
        if (event.target.id === 'settings-form') {
            const modal = document.getElementById('settings-modal');
            event.preventDefault();

            const submitButton = document.getElementById('save-settings-btn');
            
            // Prevent submission if the button is disabled due to validation errors
            if (submitButton.disabled) {
                return;
            }

            const originalText = submitButton.textContent;

            submitButton.textContent = 'Saving...';
            submitButton.disabled = true;

            const formData = new FormData(event.target);

            try {
                const response = await fetch(`${BASE_URL}index.php?page=save-settings`, {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    showNotification(result.message, 'success');
                    modal.style.display = 'none';
                    refreshInboxList();
                } else {
                    showNotification(result.message, 'error');
                }

            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred.', 'error');
            } finally {
                submitButton.textContent = originalText;
                submitButton.disabled = false;
            }
        }
    });

    // Check for URL parameters for notifications after redirect
    const urlParams = new URLSearchParams(window.location.search);
    const notificationMessage = urlParams.get('notification');
    const notificationType = urlParams.get('type');

    if (notificationMessage && notificationType) {
        showNotification(decodeURIComponent(notificationMessage), notificationType);
        
        // Clean up URL parameters to prevent notification from reappearing on refresh
        if (window.history.replaceState) {
            const url = new URL(window.location.href);
            url.searchParams.delete('notification');
            url.searchParams.delete('type');
            window.history.replaceState({path: url.href}, '', url.href);
        }
    }

    const loginForm = document.getElementById('login-form');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitButton = e.target.querySelector('button[type="submit"]');
            const originalText = submitButton.textContent;

            submitButton.textContent = 'Logging in...';
            submitButton.disabled = true;

            const formData = new FormData(loginForm);
            let result = null;
            try {
                const response = await fetch(BASE_URL + 'login', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                });
                result = await response.json();
                if (result.success) {
                    window.location.href = result.redirect;
                } else {
                    showNotification(result.message, 'error');
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred.', 'error');
            } finally {
                if (!result || !result.success) {
                    submitButton.textContent = originalText;
                    submitButton.disabled = false;
                }
            }
        });
    }

    const signupForm = document.getElementById('signup-form');
        if (signupForm) {
            signupForm.addEventListener('submit', async (e) => {
                e.preventDefault();
    
                const password = signupForm.querySelector('#password').value;
                const retypePassword = signupForm.querySelector('#retype_password').value;
    
                if (password !== retypePassword) {
                    showNotification('Passwords do not match.', 'error');
                    return;
                }
    
                const submitButton = e.target.querySelector('button[type="submit"]');
                const originalText = submitButton.textContent;
                submitButton.textContent = 'Signing up...';
                submitButton.disabled = true;
    
                const formData = new FormData(signupForm);
                let result = null;
                try {
                    const response = await fetch(BASE_URL + 'signup', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData
                    });
                    result = await response.json();
                    if (result.success) {
                        window.location.href = result.redirect;
                    } else {
                        showNotification(result.message, 'error');
                    }
                } catch (error) {
                    console.error('AJAX Error:', error);
                    showNotification('An unexpected error occurred.', 'error');
                } finally {
                    if (!result || !result.success) {
                        submitButton.textContent = originalText;
                        submitButton.disabled = false;
                    }
                }
            });
        }
    
                const sendingPlanCards = document.querySelectorAll('#tab-temp-1 .plan-type-card');
            
                if (sendingPlanCards.length > 0) {
                    const planTypeInput = document.getElementById('plan_type'); // Get the new hidden input
                    sendingPlanCards.forEach(card => {
                        card.addEventListener('click', () => {
                            sendingPlanCards.forEach(c => c.classList.remove('active'));
                            card.classList.add('active');
            
                            const planType = card.dataset.type;
                            if (planTypeInput) {
                                planTypeInput.value = planType; // Set the hidden input value
                            }

                            const progressivePlanForm = document.getElementById('progressive-plan-form');
                            const flatPlanForm = document.getElementById('flat-plan-form');
            
                            if (planType === 'progressive') {
                                progressivePlanForm.style.display = 'block';
                                flatPlanForm.style.display = 'none';
                            } else {
                                progressivePlanForm.style.display = 'none';
                                flatPlanForm.style.display = 'block';
                            }
                        });
                    });
                }
            
                // Function to validate Reply rate percentage and update UI
                const validateReplyRate = () => {
                    const progressiveInput = document.getElementById('progressive_reply_rate_percentage');
                    const flatInput = document.getElementById('flat_reply_rate_percentage');
                    const saveButton = document.getElementById('save-settings-btn');
                    let allValid = true;

                    const validateInput = (inputElement, hintElementId) => {
                        const value = parseInt(inputElement.value);
                        const min = parseInt(inputElement.min);
                        const max = parseInt(inputElement.max);
                        const hintElement = document.getElementById(hintElementId);

                                                if (isNaN(value) || value < min || value > max) {
                                                    hintElement.classList.remove('text-white');
                                                    hintElement.classList.add('text-danger');
                                                    
                                                    // Re-trigger shake animation on every invalid input change
                                                    hintElement.classList.remove('shake');
                                                    void hintElement.offsetWidth; // Force reflow
                                                    hintElement.classList.add('shake'); // Shake the hint element
                                                    
                                                    inputElement.classList.remove('shake'); // Ensure input doesn't shake
                                                    return false;
                                                } else {
                                                    hintElement.classList.remove('text-danger');
                                                    hintElement.classList.remove('shake'); // Stop shaking the hint element
                                                    hintElement.classList.add('text-white');
                                                    inputElement.classList.remove('shake'); // Ensure input doesn't shake
                                                    return true;
                                                }                    };

                    // Validate progressive input if visible
                    if (progressiveInput && progressiveInput.closest('.tab-content').style.display !== 'none') {
                        if (!validateInput(progressiveInput, 'progressive-reply-rate-hint')) {
                            allValid = false;
                        }
                    }

                    // Validate flat input if visible
                    if (flatInput && flatInput.closest('.tab-content').style.display !== 'none') {
                        if (!validateInput(flatInput, 'flat-reply-rate-hint')) {
                            allValid = false;
                        }
                    }
                    
                    // Disable/enable save button based on overall validity
                    if (saveButton) {
                        saveButton.disabled = !allValid;
                    }
                    return allValid;
                };

                // Attach validation to input events
                const progressiveReplyRateInput = document.getElementById('progressive_reply_rate_percentage');
                if (progressiveReplyRateInput) {
                    progressiveReplyRateInput.addEventListener('input', validateReplyRate);
                }

                const flatReplyRateInput = document.getElementById('flat_reply_rate_percentage');
                if (flatReplyRateInput) {
                    flatReplyRateInput.addEventListener('input', validateReplyRate);
                }

                // Initial validation call when modal opens
                // This needs to be called when the settings modal is opened.

    // Account Settings Page Logic
    const editEmailBtn = document.getElementById('edit-email-btn');
    const changeEmailForm = document.getElementById('change-email-form');
    const emailDisplay = document.getElementById('email-display');
    const currentEmailDisplay = document.getElementById('current-email-display');

    if (editEmailBtn && changeEmailForm && emailDisplay) {
        editEmailBtn.addEventListener('click', () => {
            emailDisplay.classList.add('hidden');
            changeEmailForm.classList.remove('hidden');
            document.getElementById('email').focus();
        });

        changeEmailForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitButton = changeEmailForm.querySelector('button[type="submit"]');
            const originalText = submitButton.textContent;
            const formData = new FormData(changeEmailForm);

            const buttonRect = submitButton.getBoundingClientRect();
            submitButton.style.minWidth = `${buttonRect.width}px`;
            submitButton.style.minHeight = `${buttonRect.height}px`;
            submitButton.textContent = 'Saving...';
            submitButton.disabled = true;

            try {
                const response = await fetch(BASE_URL + 'update-email-ajax', {
                    method: 'POST',
                    headers: { 'X-Requested-WITH': 'XMLHttpRequest' },
                    body: formData
                });
                const result = await response.json();

                if (result.success) {
                    showNotification(result.message, 'success');
                    // Update displayed email and toggle back
                    currentEmailDisplay.value = result.newEmail;
                    emailDisplay.classList.remove('hidden');
                    changeEmailForm.classList.add('hidden');
                } else {
                    showNotification(result.message, 'error');
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred.', 'error');
            } finally {
                submitButton.textContent = originalText;
                submitButton.disabled = false;
            }
        });
    }

    // Password Change Logic
    const changePasswordForm = document.getElementById('change-password-form');
    if (changePasswordForm) {
        changePasswordForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitButton = changePasswordForm.querySelector('button[type="submit"]');
            const originalText = submitButton.textContent;
            const formData = new FormData(changePasswordForm);

            submitButton.textContent = 'Saving...';
            submitButton.disabled = true;

            try {
                const response = await fetch(BASE_URL + 'change-password-ajax', {
                    method: 'POST',
                    headers: { 'X-Requested-WITH': 'XMLHttpRequest' },
                    body: formData
                });
                const result = await response.json();

                if (result.success) {
                    showNotification(result.message, 'success');
                    // Clear password fields on success
                    changePasswordForm.reset();
                } else {
                    showNotification(result.message, 'error');
                }
            } catch (error) {
                console.error('AJAX Error:', error);
                showNotification('An unexpected error occurred.', 'error');
            } finally {
                submitButton.textContent = originalText;
                submitButton.disabled = false;
            }
        });
    }
});