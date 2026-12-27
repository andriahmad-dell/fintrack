(() => {
    const navigationToggle = document.querySelector('[data-nav-toggle]');
    const primaryNavigation = document.getElementById('primary-navigation');

    if (!(navigationToggle instanceof HTMLButtonElement) || !(primaryNavigation instanceof HTMLElement)) {
        throw new Error('The shared navigation controls are missing.');
    }

    document.documentElement.classList.add('js');

    const setNavigationOpen = (isOpen, restoreFocus = false) => {
        navigationToggle.setAttribute('aria-expanded', String(isOpen));
        navigationToggle.setAttribute(
            'aria-label',
            isOpen ? 'Close navigation menu' : 'Open navigation menu'
        );
        primaryNavigation.classList.toggle('is-open', isOpen);

        if (restoreFocus) {
            navigationToggle.focus();
        }
    };

    navigationToggle.addEventListener('click', () => {
        const isExpanded = navigationToggle.getAttribute('aria-expanded') === 'true';
        setNavigationOpen(!isExpanded);
    });

    primaryNavigation.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a')) {
            setNavigationOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && navigationToggle.getAttribute('aria-expanded') === 'true') {
            setNavigationOpen(false, true);
        }
    });

    const previewAction = document.querySelector('[data-preview-action]');
    const previewStatus = document.getElementById('preview-status');

    if (previewAction instanceof HTMLButtonElement && previewStatus instanceof HTMLElement) {
        previewAction.addEventListener('click', () => {
            previewStatus.textContent = 'Preview only. No information was saved.';
        });
    }

    const budgetForm = document.querySelector('[data-budget-form]');

    if (budgetForm instanceof HTMLFormElement) {
        const lineItems = budgetForm.querySelector('[data-budget-line-items]');
        const lineTemplate = document.getElementById('budget-line-template');
        const addLineButton = budgetForm.querySelector('[data-add-budget-line]');
        const status = document.getElementById('budget-status');
        const globalError = budgetForm.querySelector('[data-budget-global-error]');
        const monthError = document.querySelector('[data-month-error]');
        const monthInput = document.getElementById('budget-month');

        if (
            !(lineItems instanceof HTMLElement)
            || !(lineTemplate instanceof HTMLTemplateElement)
            || !(addLineButton instanceof HTMLButtonElement)
            || !(status instanceof HTMLElement)
            || !(globalError instanceof HTMLElement)
            || !(monthError instanceof HTMLElement)
            || !(monthInput instanceof HTMLInputElement)
        ) {
            throw new Error('The budget form controls are incomplete.');
        }

        let nextLineIndex = Array.from(lineItems.querySelectorAll('[data-line-index]'))
            .reduce((nextIndex, row) => Math.max(nextIndex, Number(row.getAttribute('data-line-index')) + 1), 0);

        const clearErrors = () => {
            globalError.hidden = true;
            globalError.textContent = '';
            monthError.hidden = true;
            monthError.textContent = '';
            monthInput.removeAttribute('aria-invalid');

            lineItems.querySelectorAll('[data-field-error]').forEach((error) => {
                if (!(error instanceof HTMLElement)) {
                    return;
                }

                error.hidden = true;
                error.textContent = '';
            });
            lineItems.querySelectorAll('[aria-invalid="true"]').forEach((input) => {
                input.removeAttribute('aria-invalid');
            });
        };

        const showError = (field, message) => {
            if (field === 'year_month') {
                monthError.textContent = `Error: ${message}`;
                monthError.hidden = false;
                monthInput.setAttribute('aria-invalid', 'true');
                monthInput.focus();
                return;
            }

            const match = /^line_items\.(\d+)\.(name|category|planned_amount)$/.exec(field);

            if (match) {
                const errorField = field;
                const error = lineItems.querySelector(`[data-field-error="${errorField}"]`);
                const row = lineItems.querySelector(`[data-line-index="${match[1]}"]`);
                const input = row instanceof HTMLElement
                    ? row.querySelector(
                        match[2] === 'name'
                            ? '[data-line-name]'
                            : match[2] === 'category'
                                ? '[data-line-category]'
                                : '[data-line-planned]'
                    )
                    : null;

                if (error instanceof HTMLElement && input instanceof HTMLInputElement) {
                    error.textContent = `Error: ${message}`;
                    error.hidden = false;
                    input.setAttribute('aria-invalid', 'true');
                    input.focus();
                    return;
                }
            }

            globalError.textContent = `Error: ${message}`;
            globalError.hidden = false;
            globalError.focus();
        };

        const appendLineItem = () => {
            const index = nextLineIndex;
            nextLineIndex += 1;
            const fragment = lineTemplate.content.cloneNode(true);
            const row = fragment.querySelector('[data-budget-line]');

            if (!(row instanceof HTMLFieldSetElement)) {
                throw new Error('The budget line item template is invalid.');
            }

            row.setAttribute('data-line-index', String(index));
            const fields = [
                ['name', '[data-line-name]', '[data-line-name-label]'],
                ['category', '[data-line-category]', '[data-line-category-label]'],
                ['planned_amount', '[data-line-planned]', '[data-line-planned-label]'],
            ];

            fields.forEach(([name, selector, labelSelector]) => {
                const input = row.querySelector(selector);
                const label = row.querySelector(labelSelector);
                const id = `budget-line-${index}-${name}`;

                if (!(input instanceof HTMLInputElement) || !(label instanceof HTMLLabelElement)) {
                    throw new Error('The budget line item template is incomplete.');
                }

                input.id = id;
                input.name = `line_items[${index}][${name}]`;
                input.setAttribute('aria-describedby', `${id}-error`);
                label.htmlFor = id;
            });

            const errors = row.querySelectorAll('[data-field-error]');
            ['name', 'category', 'planned_amount'].forEach((field, fieldIndex) => {
                const error = errors[fieldIndex];

                if (error instanceof HTMLElement) {
                    error.id = `budget-line-${index}-${field}-error`;
                    error.setAttribute('data-field-error', `line_items.${index}.${field}`);

                    const input = row.querySelector(
                        field === 'name'
                            ? '[data-line-name]'
                            : field === 'category'
                                ? '[data-line-category]'
                                : '[data-line-planned]'
                    );

                    if (input instanceof HTMLInputElement) {
                        input.setAttribute('aria-describedby', error.id);
                    }
                }
            });

            const plannedInput = row.querySelector('[data-line-planned]');
            const plannedHelp = row.querySelector('.field-help');
            const plannedError = errors[2];

            if (
                plannedInput instanceof HTMLInputElement
                && plannedHelp instanceof HTMLElement
                && plannedError instanceof HTMLElement
            ) {
                plannedHelp.id = `budget-line-${index}-planned_amount-help`;
                plannedInput.setAttribute('aria-describedby', `${plannedHelp.id} ${plannedError.id}`);
            }

            const legend = row.querySelector('legend');

            if (legend instanceof HTMLElement) {
                legend.textContent = `Line item ${index + 1}`;
            }

            lineItems.append(fragment);
            const firstInput = lineItems.querySelector(
                `[data-line-index="${index}"] [data-line-name]`
            );

            if (firstInput instanceof HTMLInputElement) {
                firstInput.focus();
            }
        };

        addLineButton.addEventListener('click', appendLineItem);

        lineItems.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) {
                return;
            }

            const removeButton = event.target.closest('[data-remove-budget-line]');
            const row = removeButton?.closest('[data-budget-line]');

            if (!(removeButton instanceof HTMLButtonElement) || !(row instanceof HTMLElement)) {
                return;
            }

            if (lineItems.querySelectorAll('[data-budget-line]').length <= 1) {
                showError('line_items', 'Keep at least one line item.');
                return;
            }

            const previousRow = row.previousElementSibling;
            const nextRow = row.nextElementSibling;
            row.remove();
            const focusTarget = previousRow?.querySelector('[data-line-name]')
                ?? nextRow?.querySelector('[data-line-name]')
                ?? addLineButton;

            if (focusTarget instanceof HTMLElement) {
                focusTarget.focus();
            }
        });

        budgetForm.addEventListener('submit', (event) => {
            event.preventDefault();
            clearErrors();
            status.textContent = 'Saving budget...';
            const submitButton = budgetForm.querySelector('button[type="submit"]');

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            const items = Array.from(lineItems.querySelectorAll('[data-budget-line]')).map((row, index) => {
                const item = {};
                const idInput = row.querySelector('[data-line-item-id]');
                const nameInput = row.querySelector('[data-line-name]');
                const categoryInput = row.querySelector('[data-line-category]');
                const plannedInput = row.querySelector('[data-line-planned]');

                row.setAttribute('data-line-index', String(index));
                ['name', 'category', 'planned_amount'].forEach((field) => {
                    const error = row.querySelector(
                        field === 'name'
                            ? '[data-line-name] ~ [data-field-error]'
                            : field === 'category'
                                ? '[data-line-category] ~ [data-field-error]'
                                : '[data-line-planned] ~ [data-field-error]'
                    );

                    if (error instanceof HTMLElement) {
                        error.setAttribute('data-field-error', `line_items.${index}.${field}`);
                    }
                });

                if (idInput instanceof HTMLInputElement) {
                    item.id = idInput.value;
                }

                item.name = nameInput instanceof HTMLInputElement ? nameInput.value : '';
                item.category = categoryInput instanceof HTMLInputElement ? categoryInput.value : '';
                item.planned_amount = plannedInput instanceof HTMLInputElement ? plannedInput.value : '';

                return item;
            });
            const method = budgetForm.dataset.httpMethod;
            const monthField = budgetForm.elements.namedItem('year_month');
            const payload = { line_items: items };

            if (method === 'POST') {
                payload.year_month = monthField instanceof HTMLInputElement
                    ? monthField.value
                    : budgetForm.dataset.budgetMonth;
            }

            fetch(budgetForm.action, {
                method,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': budgetForm.elements.namedItem('_csrf')?.value ?? '',
                },
                body: JSON.stringify(payload),
            })
                .then(async (response) => {
                    let result;

                    try {
                        result = await response.json();
                    } catch {
                        throw new Error('The server returned an unreadable response.');
                    }

                    if (!response.ok) {
                        showError(result.error?.field ?? 'request', result.error?.message ?? 'The budget could not be saved.');
                        status.textContent = '';
                        return;
                    }

                    const savedMonth = result.budget?.year_month ?? budgetForm.dataset.budgetMonth;
                    window.location.assign(`/budgets?year_month=${encodeURIComponent(savedMonth)}`);
                })
                .catch(() => {
                    globalError.textContent = 'Error: The budget could not be saved. Check your connection and try again.';
                    globalError.hidden = false;
                    globalError.focus();
                    status.textContent = '';
                })
                .finally(() => {
                    if (submitButton instanceof HTMLButtonElement) {
                        submitButton.disabled = false;
                    }
                });
        });
    }

    document.querySelectorAll('[data-budget-archive], [data-budget-retire]').forEach((budgetArchive) => {
        if (!(budgetArchive instanceof HTMLFormElement)) {
            return;
        }
        budgetArchive.addEventListener('submit', async (event) => {
            event.preventDefault();
            const failureMessage = budgetArchive.hasAttribute('data-budget-retire')
                ? 'The budget line could not be retired.' : 'The budget could not be archived.';
            const error = budgetArchive.querySelector('[data-budget-archive-error]');
            const button = budgetArchive.querySelector('button[type="submit"]');
            if (!(error instanceof HTMLElement) || !(button instanceof HTMLButtonElement)) {
                throw new Error('The budget archive controls are incomplete.');
            }
            error.hidden = true;
            button.disabled = true;
            try {
                const response = await fetch(budgetArchive.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-Token': budgetArchive.elements.namedItem('_csrf')?.value ?? '',
                    },
                });
                const result = await response.json();
                if (!response.ok) {
                    throw new Error(result.error?.message ?? failureMessage);
                }
                window.location.reload();
            } catch (failure) {
                error.textContent = failure instanceof Error ? failure.message : failureMessage;
                error.hidden = false;
                button.disabled = false;
            }
        });
    });

    document.querySelectorAll('[data-bill-json-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const globalError = form.querySelector('[data-bill-global-error]');
        const status = form.querySelector('.status-message');

        if (!(globalError instanceof HTMLElement) || !(status instanceof HTMLElement)) {
            throw new Error('The bill form controls are incomplete.');
        }

        const clearErrors = () => {
            globalError.hidden = true;
            globalError.textContent = '';
            form.querySelectorAll('[data-bill-error]').forEach((error) => {
                if (error instanceof HTMLElement) {
                    error.hidden = true;
                    error.textContent = '';
                }
            });
            form.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
                control.removeAttribute('aria-invalid');
            });
        };

        const showError = (field, message) => {
            const error = Array.from(form.querySelectorAll('[data-bill-error]'))
                .find((candidate) => candidate instanceof HTMLElement && candidate.dataset.billError === field);
            const namedControl = form.elements.namedItem(field);
            const control = namedControl instanceof RadioNodeList ? namedControl.item(0) : namedControl;

            if (error instanceof HTMLElement) {
                error.textContent = `Error: ${message}`;
                error.hidden = false;

                if (control instanceof HTMLElement) {
                    control.setAttribute('aria-invalid', 'true');
                    control.focus();
                } else {
                    error.focus();
                }

                return;
            }

            globalError.textContent = `Error: ${message}`;
            globalError.hidden = false;
            globalError.focus();
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                return;
            }
            clearErrors();
            status.textContent = 'Saving bill...';
            const submitButton = form.querySelector('button[type="submit"]');
            const payload = Object.fromEntries(new FormData(form).entries());
            const csrfToken = payload._csrf;
            delete payload._csrf;
            delete payload.csrf_token;

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(form.action, {
                    method: form.dataset.httpMethod ?? 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: JSON.stringify(payload),
                });
                let result;

                try {
                    result = await response.json();
                } catch {
                    throw new Error('The server returned an unreadable response.');
                }

                if (!response.ok) {
                    showError(result.error?.field ?? 'request', result.error?.message ?? 'The bill could not be saved.');
                    status.textContent = '';
                    return;
                }

                status.textContent = 'Saved. Refreshing bill records...';
                window.location.assign(response.headers.get('Location') ?? window.location.href);
            } catch {
                globalError.textContent = 'Error: The bill could not be saved. Check your connection and try again.';
                globalError.hidden = false;
                globalError.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-salary-json-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const globalError = form.querySelector('[data-salary-global-error]');
        const status = form.querySelector('.status-message');

        if (!(globalError instanceof HTMLElement) || !(status instanceof HTMLElement)) {
            throw new Error('The salary form controls are incomplete.');
        }

        const clearErrors = () => {
            globalError.hidden = true;
            globalError.textContent = '';
            form.querySelectorAll('[data-salary-error]').forEach((error) => {
                if (error instanceof HTMLElement) {
                    error.hidden = true;
                    error.textContent = '';
                }
            });
            form.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
                control.removeAttribute('aria-invalid');
            });
        };

        const showError = (field, message) => {
            const error = Array.from(form.querySelectorAll('[data-salary-error]'))
                .find((candidate) => candidate instanceof HTMLElement && candidate.dataset.salaryError === field);
            const namedControl = form.elements.namedItem(field);
            const control = namedControl instanceof RadioNodeList ? namedControl.item(0) : namedControl;

            if (error instanceof HTMLElement) {
                error.textContent = `Error: ${message}`;
                error.hidden = false;

                if (control instanceof HTMLElement) {
                    control.setAttribute('aria-invalid', 'true');
                    control.focus();
                } else {
                    error.focus();
                }

                return;
            }

            globalError.textContent = `Error: ${message}`;
            globalError.hidden = false;
            globalError.focus();
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                return;
            }
            clearErrors();
            status.textContent = 'Saving salary record...';
            const submitButton = form.querySelector('button[type="submit"]');
            const payload = Object.fromEntries(new FormData(form).entries());
            const csrfToken = payload._csrf;
            delete payload._csrf;
            delete payload.csrf_token;
            if (form.hasAttribute('data-salary-correction')) {
                payload.components = Array.from(form.querySelectorAll('[data-salary-component]')).map((component) => ({
                    id: component.querySelector('[data-component-id]').value,
                    component_type: component.querySelector('[data-component-type]').value,
                    amount: component.querySelector('[data-component-amount]').value,
                    notes: component.querySelector('[data-component-notes]').value,
                }));
            }

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(form.action, {
                    method: form.dataset.httpMethod ?? 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: JSON.stringify(payload),
                });
                let result;

                try {
                    result = await response.json();
                } catch {
                    throw new Error('The server returned an unreadable response.');
                }

                if (!response.ok) {
                    showError(
                        result.error?.field ?? 'request',
                        result.error?.message ?? 'The salary record could not be saved.'
                    );
                    status.textContent = '';
                    return;
                }

                status.textContent = 'Saved. Refreshing salary records...';
                window.location.assign(response.headers.get('Location') ?? window.location.href);
            } catch {
                globalError.textContent = 'Error: The salary record could not be saved. Check your connection and try again.';
                globalError.hidden = false;
                globalError.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-other-income-json-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const globalError = form.querySelector('[data-other-income-global-error]');
        const status = form.querySelector('.status-message');

        if (!(globalError instanceof HTMLElement) || !(status instanceof HTMLElement)) {
            throw new Error('The other-income form controls are incomplete.');
        }

        const clearErrors = () => {
            globalError.hidden = true;
            globalError.textContent = '';
            form.querySelectorAll('[data-other-income-error]').forEach((error) => {
                if (error instanceof HTMLElement) {
                    error.hidden = true;
                    error.textContent = '';
                }
            });
            form.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
                control.removeAttribute('aria-invalid');
            });
        };

        const showError = (field, message) => {
            const error = Array.from(form.querySelectorAll('[data-other-income-error]'))
                .find((candidate) => candidate instanceof HTMLElement && candidate.dataset.otherIncomeError === field);
            const namedControl = form.elements.namedItem(field);
            const control = namedControl instanceof RadioNodeList ? namedControl.item(0) : namedControl;

            if (error instanceof HTMLElement) {
                error.textContent = `Error: ${message}`;
                error.hidden = false;

                if (control instanceof HTMLElement) {
                    control.setAttribute('aria-invalid', 'true');
                    control.focus();
                } else {
                    error.focus();
                }

                return;
            }

            globalError.textContent = `Error: ${message}`;
            globalError.hidden = false;
            globalError.focus();
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                return;
            }
            clearErrors();
            status.textContent = 'Saving...';
            const submitButton = form.querySelector('button[type="submit"]');
            const payload = Object.fromEntries(new FormData(form).entries());
            const csrfToken = payload._csrf;
            delete payload._csrf;
            delete payload.csrf_token;
            const method = (form.dataset.httpMethod ?? form.method ?? 'POST').toUpperCase();

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(form.action, {
                    method,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: JSON.stringify(payload),
                });
                let result;

                try {
                    result = await response.json();
                } catch {
                    throw new Error('The server returned an unreadable response.');
                }

                if (!response.ok) {
                    showError(
                        result.error?.field ?? 'request',
                        result.error?.message ?? 'The request could not be saved.'
                    );
                    status.textContent = '';
                    return;
                }

                status.textContent = 'Saved. Refreshing other income...';
                window.location.assign(response.headers.get('Location') ?? window.location.href);
            } catch {
                globalError.textContent = 'Error: The request could not be saved. Check your connection and try again.';
                globalError.hidden = false;
                globalError.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-accounts-json-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const globalError = form.querySelector('[data-accounts-global-error]');
        const status = form.querySelector('.status-message');

        if (!(globalError instanceof HTMLElement) || !(status instanceof HTMLElement)) {
            throw new Error('The accounts form controls are incomplete.');
        }

        const clearErrors = () => {
            globalError.hidden = true;
            globalError.textContent = '';
            form.querySelectorAll('[data-accounts-error]').forEach((error) => {
                if (error instanceof HTMLElement) {
                    error.hidden = true;
                    error.textContent = '';
                }
            });
            form.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
                control.removeAttribute('aria-invalid');
            });
        };

        const showError = (field, message) => {
            const error = Array.from(form.querySelectorAll('[data-accounts-error]'))
                .find((candidate) => candidate instanceof HTMLElement && candidate.dataset.accountsError === field);
            const namedControl = form.elements.namedItem(field);
            const control = namedControl instanceof RadioNodeList ? namedControl.item(0) : namedControl;

            if (error instanceof HTMLElement) {
                error.textContent = `Error: ${message}`;
                error.hidden = false;

                if (control instanceof HTMLElement) {
                    control.setAttribute('aria-invalid', 'true');
                    control.focus();
                } else {
                    error.focus();
                }

                return;
            }

            globalError.textContent = `Error: ${message}`;
            globalError.hidden = false;
            globalError.focus();
        };

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            clearErrors();
            status.textContent = 'Saving...';
            const submitButton = form.querySelector('button[type="submit"]');
            const payload = Object.fromEntries(new FormData(form).entries());
            const csrfToken = payload._csrf;
            delete payload._csrf;
            delete payload.csrf_token;
            const method = (form.dataset.httpMethod ?? form.method ?? 'POST').toUpperCase();
            let targetUrl = form.action;

            if (form.hasAttribute('data-snapshot-form')) {
                const accountId = typeof payload.account_id === 'string' ? payload.account_id.trim() : '';

                if (accountId === '') {
                    showError('account_id', 'Select an account for this snapshot.');
                    status.textContent = '';
                    return;
                }

                targetUrl = `/accounts/${encodeURIComponent(accountId)}/snapshots`;
                delete payload.account_id;
            }

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(targetUrl, {
                    method,
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: JSON.stringify(payload),
                });
                let result;

                try {
                    result = await response.json();
                } catch {
                    throw new Error('The server returned an unreadable response.');
                }

                if (!response.ok) {
                    showError(
                        result.error?.field ?? 'request',
                        result.error?.message ?? 'The request could not be saved.'
                    );
                    status.textContent = '';
                    return;
                }

                status.textContent = 'Saved. Refreshing accounts...';
                window.location.assign(response.headers.get('Location') ?? window.location.href);
            } catch {
                globalError.textContent = 'Error: The request could not be saved. Check your connection and try again.';
                globalError.hidden = false;
                globalError.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-payslip-upload-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const status = form.querySelector('[data-payslip-upload-status]');
        const error = form.querySelector('[data-payslip-upload-error]');

        if (!(status instanceof HTMLElement) || !(error instanceof HTMLElement)) {
            throw new Error('The payslip upload controls are incomplete.');
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            error.hidden = true;
            error.textContent = '';
            status.textContent = 'Uploading to private local review...';
            const submitButton = form.querySelector('button[type="submit"]');
            const formData = new FormData(form);
            const csrfToken = formData.get('_csrf');

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: formData,
                });
                const result = await response.json();

                if (!response.ok) {
                    error.textContent = `Error: ${result.error?.message ?? 'The payslip could not be uploaded.'}`;
                    error.hidden = false;
                    error.focus();
                    status.textContent = '';
                    return;
                }

                window.location.assign(response.headers.get('Location') ?? '/payslips');
            } catch {
                error.textContent = 'Error: The payslip could not be uploaded. Check the connection and try again.';
                error.hidden = false;
                error.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-payslip-review-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const status = form.querySelector('[data-payslip-review-status]');
        const error = form.querySelector('[data-payslip-review-error]');

        if (!(status instanceof HTMLElement) || !(error instanceof HTMLElement)) {
            throw new Error('The payslip review controls are incomplete.');
        }

        form.querySelectorAll('[data-review-value], [data-review-component]').forEach((control) => {
            if (!(control instanceof HTMLInputElement)) {
                return;
            }

            const componentIndex = control.dataset.reviewComponent;
            const field = componentIndex === undefined
                ? control.dataset.reviewValue
                : `components.${componentIndex}.${control.dataset.reviewComponentField}`;

            if (typeof field !== 'string') {
                return;
            }

            const checkbox = Array.from(form.querySelectorAll('input[name="reviewed_fields[]"]'))
                .find((candidate) => candidate instanceof HTMLInputElement && candidate.value === field);

            control.addEventListener('input', () => {
                if (checkbox instanceof HTMLInputElement) {
                    checkbox.checked = false;
                }
            });
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            error.hidden = true;
            error.textContent = '';
            status.textContent = 'Saving reviewed values...';
            const formData = new FormData(form);
            const csrfToken = formData.get('_csrf');
            const corrections = {};
            const reviewedFields = formData.getAll('reviewed_fields[]').filter(
                (field) => typeof field === 'string'
            );

            form.querySelectorAll('[data-review-value]').forEach((control) => {
                if (
                    control instanceof HTMLInputElement
                    && typeof control.dataset.reviewValue === 'string'
                ) {
                    corrections[control.dataset.reviewValue] = control.value;
                }
            });

            const componentRows = new Map();
            form.querySelectorAll('[data-review-component]').forEach((control) => {
                if (
                    !(control instanceof HTMLInputElement)
                    || typeof control.dataset.reviewComponent !== 'string'
                    || typeof control.dataset.reviewComponentField !== 'string'
                ) {
                    return;
                }

                const index = Number(control.dataset.reviewComponent);

                if (!Number.isInteger(index) || index < 0 || index > 99) {
                    return;
                }

                const component = componentRows.get(index) ?? {};
                component[control.dataset.reviewComponentField] = control.value;
                componentRows.set(index, component);
            });

            if (componentRows.size > 0) {
                corrections.components = Array.from(componentRows.entries())
                    .sort(([left], [right]) => left - right)
                    .map(([, component]) => component);
            }

            const submitButton = form.querySelector('button[type="submit"]');

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(form.action, {
                    method: 'PUT',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: JSON.stringify({
                        corrections,
                        reviewed_fields: reviewedFields,
                    }),
                });
                const result = await response.json();

                if (!response.ok) {
                    error.textContent = `Error: ${result.error?.message ?? 'The review could not be saved.'}`;
                    error.hidden = false;
                    error.focus();
                    status.textContent = '';
                    return;
                }

                status.textContent = 'Review saved. Approve only after checking every value.';
            } catch {
                error.textContent = 'Error: The review could not be saved. Check the connection and try again.';
                error.hidden = false;
                error.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-payslip-approval-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const status = form.querySelector('[data-payslip-approval-status]');
        const error = form.querySelector('[data-payslip-approval-error]');

        if (!(status instanceof HTMLElement) || !(error instanceof HTMLElement)) {
            throw new Error('The payslip approval controls are incomplete.');
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            error.hidden = true;
            error.textContent = '';
            const formData = new FormData(form);
            const csrfToken = formData.get('_csrf');
            const confirmed = formData.get('confirmed') === '1';
            status.textContent = 'Saving approved salary...';
            const submitButton = form.querySelector('button[type="submit"]');

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            let approved = false;

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                    body: JSON.stringify({ confirmed }),
                });
                const result = await response.json();

                if (!response.ok) {
                    error.textContent = `Error: ${result.error?.message ?? 'The salary could not be approved.'}`;
                    error.hidden = false;
                    error.focus();
                    status.textContent = '';
                    return;
                }

                status.textContent = result.source_cleanup_pending
                    ? 'Salary saved. Private source cleanup is pending and will be retried.'
                    : 'Salary saved. The approved record is available in manual salary review.';
                approved = true;
            } catch {
                error.textContent = 'Error: The salary could not be approved. Check the connection and try again.';
                error.hidden = false;
                error.focus();
                status.textContent = '';
            } finally {
                if (submitButton instanceof HTMLButtonElement && !approved) {
                    submitButton.disabled = false;
                }
            }
        });
    });

    document.querySelectorAll('[data-payslip-source-delete-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const status = form.querySelector('[data-payslip-source-status]');

        if (!(status instanceof HTMLElement)) {
            throw new Error('The payslip source-removal status is missing.');
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const formData = new FormData(form);
            const csrfToken = formData.get('_csrf');
            const submitButton = form.querySelector('button[type="submit"]');

            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(form.action, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-Token': typeof csrfToken === 'string' ? csrfToken : '',
                    },
                });

                if (!response.ok) {
                    const result = await response.json();
                    status.textContent = `Error: ${result.error?.message ?? 'The source could not be deleted.'}`;
                    return;
                }

                status.textContent = 'Original and source evidence deleted.';
                form.remove();
                document.querySelector('.payslip-evidence')?.remove();
            } catch {
                status.textContent = 'Error: The source could not be deleted. Check the connection and retry.';
            } finally {
                if (submitButton instanceof HTMLButtonElement) {
                    submitButton.disabled = false;
                }
            }
        });
    });
    const rentalForms = Array.from(document.querySelectorAll('[data-rental-form]'))
        .filter((form) => form instanceof HTMLFormElement);
    const rentalSuccess = document.querySelector('[data-rental-success]');
    const rentalFlashKey = 'fintrack-rental-saved';

    if (rentalSuccess instanceof HTMLElement) {
        try {
            const saved = window.sessionStorage.getItem(rentalFlashKey);
            if (saved !== null) {
                window.sessionStorage.removeItem(rentalFlashKey);
                const { action, method } = JSON.parse(saved);
                const savedForm = rentalForms.find((form) => form.action === action && form.dataset.httpMethod === method);
                const message = savedForm?.querySelector('.status-message') ?? rentalSuccess;
                if (message instanceof HTMLElement) {
                    message.textContent = 'Rental record saved.';
                    message.focus();
                }
            }
        } catch (exception) {
            console.error('Rental save confirmation is unavailable.', exception);
        }
    }

    rentalForms.forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                return;
            }
            rentalForms.forEach((rentalForm) => {
                const status = rentalForm.querySelector('.status-message');
                if (status instanceof HTMLElement) {
                    status.textContent = '';
                }
            });
            if (rentalSuccess instanceof HTMLElement) {
                rentalSuccess.textContent = '';
            }
            if (!form.reportValidity()) {
                return;
            }
            const error = form.querySelector('[data-rental-error]');
            const submit = form.querySelector('button[type="submit"]');
            const values = new FormData(form);
            const token = values.get('_csrf');
            const body = {};
            const allocations = [];
            for (const [key, value] of values.entries()) {
                if (typeof value !== 'string' || value === '' || key === '_csrf') {
                    continue;
                }
                if (key === 'account_choice') {
                    if (value === 'unallocated') {
                        body.unallocated = true;
                    } else {
                        body.account_id = value;
                    }
                } else if (key.startsWith('allocation_')) {
                    allocations.push({ property_id: key.slice('allocation_'.length), amount: value });
                } else {
                    body[key] = value;
                }
            }
            if (allocations.length > 0) {
                body.allocations = allocations;
            }
            if (error instanceof HTMLElement) {
                error.hidden = true;
                error.textContent = '';
            }
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = true;
            }
            try {
                const response = await fetch(form.action, {
                    method: form.dataset.httpMethod ?? 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                    body: JSON.stringify(body),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload.error?.message ?? 'The rental record could not be saved.');
                }
                try {
                    window.sessionStorage.setItem(rentalFlashKey, JSON.stringify({
                        action: form.action,
                        method: form.dataset.httpMethod,
                    }));
                } catch (exception) {
                    const status = form.querySelector('.status-message');
                    if (status instanceof HTMLElement) {
                        status.textContent = 'Rental record saved. Reload the page to see the update.';
                        status.focus();
                    }
                    console.error('Rental save confirmation could not be preserved.', exception);
                    return;
                }
                window.location.reload();
            } catch (exception) {
                if (error instanceof HTMLElement) {
                    error.textContent = exception instanceof Error ? exception.message : 'The rental record could not be saved.';
                    error.hidden = false;
                    error.focus();
                }
            } finally {
                if (submit instanceof HTMLButtonElement) {
                    submit.disabled = false;
                }
            }
        });
    });
    const goalSuccess = document.querySelector('[data-goal-success]');
    if (goalSuccess instanceof HTMLElement) {
        try {
            const goalMessage = window.sessionStorage.getItem('fintrack-goal-saved');
            if (goalMessage !== null) {
                window.sessionStorage.removeItem('fintrack-goal-saved');
                goalSuccess.textContent = goalMessage === '1' ? 'Goal saved.' : goalMessage;
                goalSuccess.focus();
            }
        } catch (exception) {
            console.error('Goal save confirmation is unavailable.', exception);
        }
    }

    document.querySelectorAll('[data-goal-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (goalSuccess instanceof HTMLElement) {
                goalSuccess.textContent = '';
            }
            if (!form.reportValidity()) {
                return;
            }
            if (form.dataset.httpMethod === 'DELETE' && !window.confirm('Delete this progress entry? The linked transaction will not change.')) {
                return;
            }
            const error = form.querySelector('[data-goal-error]');
            const submit = form.querySelector('button[type="submit"]');
            const values = new FormData(form);
            const token = values.get('_csrf');
            const body = {};
            for (const [key, value] of values.entries()) {
                if (typeof value === 'string' && key !== '_csrf' && value !== '') {
                    body[key] = value;
                }
            }
            if (error instanceof HTMLElement) {
                error.textContent = '';
                error.hidden = true;
            }
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = true;
            }
            try {
                const response = await fetch(form.action, {
                    method: form.dataset.httpMethod ?? 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                    body: JSON.stringify(body),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload.error?.message ?? 'The goal could not be saved.');
                }
                let message = payload.effect ?? 'Goal saved.';
                if (typeof payload.progress_change === 'string') {
                    message += ` Progress change: Rp ${payload.progress_change}.`;
                }
                try {
                    window.sessionStorage.setItem('fintrack-goal-saved', message);
                } catch (exception) {
                    if (goalSuccess instanceof HTMLElement) {
                        goalSuccess.textContent = `${message} Reload the page to see the update.`;
                        goalSuccess.focus();
                    }
                    console.error('Goal save confirmation could not be preserved.', exception);
                    return;
                }
                window.location.reload();
            } catch (exception) {
                if (error instanceof HTMLElement) {
                    error.textContent = exception instanceof Error ? exception.message : 'The goal could not be saved.';
                    error.hidden = false;
                    error.focus();
                }
            } finally {
                if (submit instanceof HTMLButtonElement) {
                    submit.disabled = false;
                }
            }
        });
    });
    const contributionSuccess = document.querySelector('[data-contribution-success]');
    if (contributionSuccess instanceof HTMLElement) {
        try {
            const message = window.sessionStorage.getItem('fintrack-contribution-saved');
            if (message !== null) {
                window.sessionStorage.removeItem('fintrack-contribution-saved');
                contributionSuccess.textContent = message;
                contributionSuccess.focus();
            }
        } catch (exception) {
            console.error('Contribution save confirmation is unavailable.', exception);
        }
    }

    document.querySelectorAll('[data-contribution-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (contributionSuccess instanceof HTMLElement) {
                contributionSuccess.textContent = '';
            }
            if (!form.reportValidity()) {
                return;
            }
            const method = form.dataset.httpMethod ?? 'POST';
            if (method === 'DELETE' && !window.confirm('Delete this contribution? Its financial effect will be shown.')) {
                return;
            }
            const error = form.querySelector('[data-contribution-error]');
            const submit = form.querySelector('button[type="submit"]');
            const values = new FormData(form);
            const token = values.get('_csrf');
            const body = {};
            for (const [key, value] of values.entries()) {
                if (typeof value !== 'string' || key === '_csrf' || value === '') {
                    continue;
                }
                if (key === 'movement_choice') {
                    if (value === 'unallocated') {
                        body.unallocated = true;
                    } else if (value.startsWith('account:')) {
                        body.account_id = value.slice('account:'.length);
                    }
                } else {
                    body[key] = value;
                }
            }
            if (error instanceof HTMLElement) {
                error.textContent = '';
                error.hidden = true;
            }
            form.querySelectorAll('[data-contribution-invalid]').forEach((input) => {
                input.removeAttribute('aria-invalid');
                input.removeAttribute('aria-describedby');
                input.removeAttribute('data-contribution-invalid');
            });
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = true;
            }
            try {
                const response = await fetch(form.action, {
                    method,
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                    body: JSON.stringify(body),
                });
                const payload = await response.json();
                if (!response.ok) {
                    const field = payload.error?.field;
                    const fieldName = field === 'account_id' || field === 'unallocated' ? 'movement_choice' : field;
                    const input = typeof fieldName === 'string' ? form.elements.namedItem(fieldName) : null;
                    if (input instanceof HTMLElement && error instanceof HTMLElement) {
                        input.setAttribute('aria-invalid', 'true');
                        input.setAttribute('aria-describedby', error.id);
                        input.setAttribute('data-contribution-invalid', '');
                    }
                    throw new Error(payload.error?.message ?? 'The contribution could not be saved.');
                }
                let message = payload.effect ?? 'Contribution recorded.';
                if (payload.before_financial) {
                    const before = payload.before_financial;
                    message += ` Before: ${before.category}, Rp ${before.amount}, ${before.date}.`;
                }
                if (payload.after_financial) {
                    const after = payload.after_financial;
                    message += ` After: ${after.category}, Rp ${after.amount}, ${after.date}.`;
                }
                if (payload.before_financial && payload.after_financial
                    && payload.before_financial.account_id !== payload.after_financial.account_id) {
                    const accountLabel = (id) => id === null ? 'unallocated' : `account #${id}`;
                    message += ` Account changed from ${accountLabel(payload.before_financial.account_id)} to ${accountLabel(payload.after_financial.account_id)}.`;
                }
                if (typeof payload.expense_change === 'string') {
                    message += ` Expense change: Rp ${payload.expense_change}.`;
                }
                try {
                    window.sessionStorage.setItem('fintrack-contribution-saved', message);
                } catch (exception) {
                    if (contributionSuccess instanceof HTMLElement) {
                        contributionSuccess.textContent = `${message} Reload to see the update.`;
                        contributionSuccess.focus();
                    }
                    console.error('Contribution save confirmation could not be preserved.', exception);
                    return;
                }
                window.location.reload();
            } catch (exception) {
                if (error instanceof HTMLElement) {
                    error.textContent = exception instanceof Error ? exception.message : 'The contribution could not be saved.';
                    error.hidden = false;
                    error.focus();
                }
            } finally {
                if (submit instanceof HTMLButtonElement) {
                    submit.disabled = false;
                }
            }
        });
    });
    const zakatSuccess = document.querySelector('[data-zakat-success]');
    if (zakatSuccess instanceof HTMLElement) {
        try {
            const message = window.sessionStorage.getItem('fintrack-zakat-saved');
            if (message !== null) {
                window.sessionStorage.removeItem('fintrack-zakat-saved');
                zakatSuccess.textContent = message;
                zakatSuccess.focus();
            }
        } catch (exception) {
            console.error('Estimate save confirmation is unavailable.', exception);
        }
    }

    document.querySelectorAll('[data-zakat-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        form.querySelectorAll('[data-zakat-source]').forEach((source) => {
            const selected = source.querySelector('[data-zakat-selected]');
            if (!(selected instanceof HTMLInputElement)) {
                return;
            }
            const updateFields = () => {
                source.querySelectorAll('[data-zakat-rate], [data-zakat-threshold], [data-zakat-deduction]')
                    .forEach((input) => {
                        if (input instanceof HTMLInputElement) {
                            input.disabled = !selected.checked;
                            input.required = selected.checked;
                        }
                    });
            };
            selected.addEventListener('change', updateFields);
            updateFields();
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!form.reportValidity()) {
                return;
            }
            const values = new FormData(form);
            const token = values.get('_csrf');
            const error = form.querySelector('[data-zakat-error]');
            const submit = form.querySelector('button[type="submit"]');
            const body = {};
            for (const [key, value] of values.entries()) {
                if (key !== '_csrf' && typeof value === 'string') {
                    body[key] = value;
                }
            }
            if (form.dataset.zakatForm === 'estimate') {
                body.sources = Array.from(form.querySelectorAll('[data-zakat-source]'))
                    .filter((source) => source.querySelector('[data-zakat-selected]')?.checked)
                    .map((source) => ({
                        id: source.querySelector('[data-zakat-id]').value,
                        rate: source.querySelector('[data-zakat-rate]').value,
                        threshold: source.querySelector('[data-zakat-threshold]').value,
                        deduction: source.querySelector('[data-zakat-deduction]').value,
                    }));
            }
            if (error instanceof HTMLElement) {
                error.hidden = true;
                error.textContent = '';
            }
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = true;
            }
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                    body: JSON.stringify(body),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload.error?.message ?? 'The estimate could not be saved.');
                }
                try {
                    const message = form.dataset.zakatForm === 'settings' ? 'Default assumptions saved.'
                        : (form.dataset.zakatForm === 'assignment' ? 'Estimate source assigned.' : 'Estimate generated.');
                    window.sessionStorage.setItem('fintrack-zakat-saved', message);
                } catch (exception) {
                    if (zakatSuccess instanceof HTMLElement) {
                        zakatSuccess.textContent = 'Saved. Reload to review the update.';
                        zakatSuccess.focus();
                    }
                    console.error('Estimate save confirmation could not be preserved.', exception);
                    return;
                }
                window.location.reload();
            } catch (exception) {
                if (error instanceof HTMLElement) {
                    error.textContent = exception instanceof Error ? exception.message : 'The estimate could not be saved.';
                    error.hidden = false;
                    error.focus();
                }
            } finally {
                if (submit instanceof HTMLButtonElement) {
                    submit.disabled = false;
                }
            }
        });
    });
    const consumptionForm = document.querySelector('[data-consumption-form]');

    if (consumptionForm instanceof HTMLFormElement) {
        const submit = consumptionForm.querySelector('button[type="submit"]');
        const error = consumptionForm.querySelector('[data-consumption-error]');
        consumptionForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const token = consumptionForm.querySelector('[name="_csrf"]')?.value;
            const body = Object.fromEntries(new FormData(consumptionForm).entries());
            delete body._csrf;
            if (body.quantity === '') {
                body.quantity = null;
            }
            if (body.unit === '') {
                body.unit = null;
            }
            if (error instanceof HTMLElement) {
                error.hidden = true;
                error.textContent = '';
            }
            if (submit instanceof HTMLButtonElement) {
                submit.disabled = true;
            }
            try {
                const response = await fetch(consumptionForm.action, {
                    method: consumptionForm.dataset.httpMethod ?? 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                    body: JSON.stringify(body),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload.error?.message ?? 'The consumption record could not be saved.');
                }
                window.location.reload();
            } catch (exception) {
                if (error instanceof HTMLElement) {
                    error.textContent = exception instanceof Error ? exception.message : 'The consumption record could not be saved.';
                    error.hidden = false;
                    error.focus();
                }
            } finally {
                if (submit instanceof HTMLButtonElement) {
                    submit.disabled = false;
                }
            }
        });
    }
})();
