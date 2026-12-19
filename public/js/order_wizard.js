/**
 * -------------------------------------------------------------------------
 * Order plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Order.
 *
 * Order is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Order is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Order. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2009-2023 by Order plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/order
 * -------------------------------------------------------------------------
 */

/*
 * Wizards of the plugin (templates/wizard_*.html.twig): steps of the form, data loaded from
 * ajax/wizard.php, lines built in the browser and summary. The server checks everything again
 * on the creation. The dropdowns of GLPI are followed through the change handler of the form.
 */
const initWizard = (form) => {
    const type    = form.dataset.orderWizard;
    const ajaxUrl = form.dataset.orderWizardAjax;
    const numbers = JSON.parse(form.dataset.orderWizardNumber);
    const steps   = [...form.querySelectorAll('[data-wizard-step]')];
    const marks   = [...form.querySelectorAll('[data-wizard-mark]')];
    const prevButton   = form.querySelector('[data-wizard-prev]');
    const nextButton   = form.querySelector('[data-wizard-next]');
    const finishButton = form.querySelector('[data-wizard-finish]');
    const position     = form.querySelector('[data-wizard-position]');
    let current = 0;

    /* ------------------------------------------------------------ helpers */

    /** Translated text of a <template data-wizard-text>, with its %s / %d / %1$s replaced */
    const text = (key, ...args) => {
        const template = form.querySelector(`template[data-wizard-text="${key}"]`);
        let index = 0;
        return (template ? template.content.textContent : key).replace(/%(?:(\d+)\$)?([sd])/g, (match, position) => {
            const value = position !== undefined ? args[Number(position) - 1] : args[index++];
            return value === undefined ? '' : String(value);
        });
    };

    const formatNumber = (value) => {
        const [integer, decimals] = Math.abs(value).toFixed(2).split('.');
        const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, numbers.thousands);
        return (value < 0 ? '-' : '') + grouped + numbers.decimals + decimals;
    };

    const toNumber = (value) => {
        const number = Number.parseFloat(String(value ?? '').replace(',', '.'));
        return Number.isFinite(number) ? number : 0;
    };

    /** Field of the form; of several fields of the same name (not radios), the enabled one */
    const element = (name) => {
        const field = form.elements.namedItem(name);
        if (field instanceof RadioNodeList && field[0]?.type !== 'radio') {
            return [...field].find((input) => !input.disabled) ?? null;
        }
        return field;
    };

    const valueOf = (name) => {
        const field = element(name);
        if (field === null) {
            return '';
        }
        return field instanceof RadioNodeList ? field.value : field.value ?? '';
    };

    /** Value of a field as shown to the user: the label of the option, the formatted date... */
    const displayOf = (name) => {
        const field = element(name);
        if (field === null) {
            return '';
        }
        if (field instanceof RadioNodeList) {
            const checked = [...field].find((input) => input.checked);
            if (!checked) {
                return '';
            }
            return checked.dataset.wizardTypeName
                ?? checked.closest('label')?.querySelector('.fw-bold')?.textContent.trim()
                ?? checked.value;
        }
        if (field instanceof HTMLSelectElement) {
            const option = field.selectedOptions[0];
            return option && option.value !== '' && option.value !== '0' ? option.textContent.trim() : '';
        }
        if (field._flatpickr?.altInput) {
            return field._flatpickr.altInput.value;
        }
        return String(field.value ?? '').trim();
    };

    const post = async (action, data) => {
        const body = new URLSearchParams({action, ...data});
        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body,
            headers: {'X-Requested-With': 'XMLHttpRequest'},
        });
        if (!response.ok) {
            return null;
        }
        return response.json();
    };

    const fillSelect = (select, options, value, emptyLabel = '-----') => {
        select.replaceChildren(new Option(emptyLabel, '0'));
        for (const option of options) {
            select.append(new Option(option.name, option.id, false, String(option.id) === String(value)));
        }
    };

    const hiddenInput = (name, value) => {
        const input = document.createElement('input');
        input.type  = 'hidden';
        input.name  = name;
        input.value = value;
        return input;
    };

    const removeButton = (onClick) => {
        const button = document.createElement('button');
        button.type      = 'button';
        button.className = 'btn btn-sm btn-ghost-danger';
        button.title     = text('remove');
        button.setAttribute('aria-label', text('remove'));
        button.innerHTML = '<i class="ti ti-trash" aria-hidden="true"></i>';
        button.addEventListener('click', onClick);
        return button;
    };

    const cell = (content, className = '') => {
        const td = document.createElement('td');
        td.className = className;
        if (content instanceof Node) {
            td.append(content);
        } else {
            td.textContent = content;
        }
        return td;
    };

    /*
     * The dropdowns of GLPI (select2) only trigger their changes through jQuery, which calls the
     * "on" handler properties of the element and its ancestors as well: the handler property of
     * the form gets both these changes and the native ones, without any jQuery code here.
     */
    const changeHandlers = [];
    form.onchange = (event) => changeHandlers.forEach((handler) => handler(event));

    const onChange = (name, callback) => {
        changeHandlers.push((event) => {
            if (event.target.name === name) {
                callback(event);
            }
        });
    };

    const hooks = {validate: () => '', show: () => {}, summary: () => {}, pending: async () => {}};

    /* --------------------------------------------------------------- steps */

    const stepError = (index, message) => {
        let alert = steps[index].querySelector('[data-wizard-error]');
        if (!alert) {
            alert = document.createElement('div');
            alert.className = 'alert alert-danger';
            alert.setAttribute('role', 'alert');
            alert.dataset.wizardError = '';
            steps[index].querySelector('h3').after(alert);
        }
        alert.textContent = message;
        alert.classList.toggle('d-none', message === '');
    };

    const labelOf = (field) => {
        const id = field instanceof RadioNodeList ? '' : field.id;
        const label = id ? form.querySelector(`label[for="${id}"]`) : null;
        return label ? label.textContent.replace('*', '').trim() : field.name ?? '';
    };

    const validate = (index) => {
        const missing = [];
        for (const name of (steps[index].dataset.wizardRequired ?? '').split(',').filter(Boolean)) {
            const field = element(name);
            if (field === null) {
                continue;
            }
            const value = valueOf(name).trim();
            const empty = value === '' || value === '0';
            if (!(field instanceof RadioNodeList)) {
                field.classList.toggle('is-invalid', empty);
                field.nextElementSibling?.classList?.toggle('is-invalid', empty);
            }
            if (empty) {
                missing.push(labelOf(field));
            }
        }

        const message = missing.length > 0 ? text('mandatory', missing.join(', ')) : hooks.validate(index);
        stepError(index, message);
        return message === '';
    };

    const show = (index) => {
        current = Math.max(0, Math.min(steps.length - 1, index));
        steps.forEach((step, i) => {
            step.hidden = i !== current;
        });
        marks.forEach((mark, i) => mark.classList.toggle('active', i === current));
        prevButton.disabled = current === 0;
        nextButton.classList.toggle('d-none', current === steps.length - 1);
        finishButton.classList.toggle('d-none', current !== steps.length - 1);
        position.textContent = text('position', current + 1, steps.length);
        if (steps[current].hasAttribute('data-wizard-summary')) {
            fillSummary();
        }
        hooks.show(current);
    };

    const fillSummary = () => {
        for (const dd of form.querySelectorAll('[data-wizard-value]')) {
            dd.textContent = displayOf(dd.dataset.wizardValue) || text('none');
        }
        hooks.summary();
    };

    prevButton.addEventListener('click', () => show(current - 1));
    nextButton.addEventListener('click', async () => {
        // A check still running (the name leaving its field on this click) is waited for
        await hooks.pending();
        if (validate(current)) {
            show(current + 1);
        }
    });
    marks.forEach((mark, i) => mark.addEventListener('click', () => {
        if (i < current) {
            show(i);
        }
    }));
    form.addEventListener('click', (event) => {
        const link = event.target.closest('[data-wizard-goto]');
        if (link) {
            event.preventDefault();
            show(Number(link.dataset.wizardGoto));
        }
    });

    // Enter goes to the next step instead of creating the item
    form.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.target instanceof HTMLTextAreaElement || event.target instanceof HTMLButtonElement) {
            return;
        }
        event.preventDefault();
        if (current < steps.length - 1) {
            nextButton.click();
        }
    });

    form.addEventListener('submit', (event) => {
        for (let i = 0; i < steps.length; i++) {
            if (!validate(i)) {
                event.preventDefault();
                show(i);
                return;
            }
        }
    });

    /**
     * Value of a field which must not be used yet in the entity (name of a reference, number of an
     * order): checked on the server, shown by the [data-wizard-duplicate] alert of its step, which
     * blocks the step. Enter goes to the next step without any change event: the check still to
     * run or running is waited for before (hooks.pending).
     */
    const uniqueField = (action, name) => {
        const warning = element(name).closest('[data-wizard-step]').querySelector('[data-wizard-duplicate]');
        const link    = warning.querySelector('[data-wizard-duplicate-link]');
        const key     = () => `${valueOf(name).trim()}\n${valueOf('entities_id')}`;
        let checked   = null;
        let running   = Promise.resolve();
        let duplicate = false;

        const check = () => {
            const value = valueOf(name).trim();
            const asked = key();
            checked = asked;
            running = (async () => {
                const data = value !== '' ? await post(action, {[name]: value, entities_id: valueOf('entities_id')}) : null;
                if (checked !== asked) {
                    return; // an answer to an older value
                }
                duplicate = data?.exists ?? false;
                warning.classList.toggle('d-none', !duplicate);
                link.classList.toggle('d-none', !data?.url);
                link.href = data?.url ?? '#';
            })();
            return running;
        };

        onChange(name, check);
        onChange('entities_id', check);
        hooks.pending = () => (checked === key() ? running : check());
        check();

        const message = warning.querySelector('[data-wizard-duplicate-message]');
        return (index) => (duplicate && steps[index].contains(warning) ? message.textContent.trim() : '');
    };

    /* --------------------------------------------------------------- order */

    const orderWizard = () => {
        const linesStep  = form.querySelector('[data-wizard-lines]');
        const taxes      = JSON.parse(linesStep.dataset.wizardTaxes);
        const defaultTax = Number(linesStep.dataset.wizardDefaultTax);
        const analyticMandatory = linesStep.dataset.wizardAnalyticMandatory === '1';
        const lineField  = (key) => linesStep.querySelector(`[data-wizard-line="${key}"]`);
        const body       = linesStep.querySelector('[data-wizard-lines-body]');
        const emptyRow   = linesStep.querySelector('[data-wizard-lines-empty]');
        const lineError  = linesStep.querySelector('[data-wizard-line-error]');
        const info       = form.querySelector('[data-wizard-supplier-info]');
        const contacts   = form.querySelector('[data-wizard-contacts]');
        const budget     = form.querySelector('[data-wizard-budget]');
        let lines        = JSON.parse(linesStep.dataset.wizardLines);
        let references   = [];
        let budgetData   = null;
        let discountSet  = lines.length > 0;

        const rateOf = (taxesId) => taxes.find((tax) => tax.id === Number(taxesId))?.rate ?? 0;
        const lineHT = (line) => line.quantity * line.price * (1 - line.discount / 100);
        const totals = () => lines.reduce((sum, line) => {
            const ht = lineHT(line);
            return {ht: sum.ht + ht, ati: sum.ati + ht * (1 + rateOf(line.taxes_id) / 100)};
        }, {ht: 0, ati: 0});

        const renderBudget = () => {
            if (budgetData === null) {
                budget.classList.add('d-none');
                return;
            }
            const order     = totals().ht + toNumber(valueOf('port_price'));
            const available = budgetData.value - budgetData.used;
            const scale     = Math.max(budgetData.value, budgetData.used + order, 1);
            const usedBar   = budget.querySelector('[data-wizard-budget-used]');
            const orderBar  = budget.querySelector('[data-wizard-budget-order]');
            usedBar.style.width  = `${(budgetData.used / scale) * 100}%`;
            orderBar.style.width = `${(order / scale) * 100}%`;
            orderBar.classList.toggle('bg-danger', budgetData.value > 0 && order > available);
            orderBar.classList.toggle('bg-primary', !(budgetData.value > 0 && order > available));
            budget.querySelector('[data-wizard-budget-name]').textContent = budgetData.name;
            budget.querySelector('[data-wizard-budget-text]').textContent = text('budget', formatNumber(order), formatNumber(available));
            budget.classList.remove('d-none');
        };

        const renderLines = () => {
            body.querySelectorAll('tr[data-wizard-line-row]').forEach((row) => row.remove());
            emptyRow.classList.toggle('d-none', lines.length > 0);
            lines.forEach((line, index) => {
                const row = document.createElement('tr');
                row.dataset.wizardLineRow = '';
                const ht = lineHT(line);
                row.append(
                    cell(line.free ? text('free') : line.type_name ?? ''),
                    cell(line.name),
                    cell(String(line.quantity), 'text-end'),
                    cell(formatNumber(line.price), 'text-end'),
                    cell(formatNumber(line.discount), 'text-end'),
                    cell(formatNumber(ht), 'text-end'),
                    cell(formatNumber(ht * (1 + rateOf(line.taxes_id) / 100)), 'text-end'),
                    cell(removeButton(() => {
                        lines.splice(index, 1);
                        renderLines();
                    }), 'text-end'),
                );
                for (const key of ['free', 'reference_id', 'itemtype', 'type_name', 'name', 'quantity', 'price', 'discount', 'taxes_id', 'analytic_id']) {
                    row.lastChild.append(hiddenInput(`lines[${index}][${key}]`, key === 'free' ? (line.free ? 1 : 0) : line[key] ?? ''));
                }
                body.insertBefore(row, emptyRow);
            });

            const sum = totals();
            form.querySelectorAll('[data-wizard-total="ht"]').forEach((node) => {
                node.textContent = formatNumber(sum.ht);
            });
            form.querySelectorAll('[data-wizard-total="ati"]').forEach((node) => {
                node.textContent = formatNumber(sum.ati);
            });
            renderBudget();
        };

        const fillItemtypes = () => {
            const select = lineField('itemtype');
            const value  = select.value;
            const free   = select.querySelector('option[value="free"]');
            select.replaceChildren(select.options[0]);
            const seen = new Map();
            for (const reference of references) {
                seen.set(reference.itemtype, reference.type_name);
            }
            for (const [itemtype, name] of seen) {
                select.append(new Option(name, itemtype));
            }
            if (free) {
                select.append(free);
            }
            select.value = [...select.options].some((option) => option.value === value) ? value : '';
            fillReferences();
        };

        const fillReferences = () => {
            const itemtype = lineField('itemtype').value;
            const isFree   = itemtype === 'free';
            lineField('reference').classList.toggle('d-none', isFree);
            lineField('name').classList.toggle('d-none', !isFree);
            fillSelect(
                lineField('reference'),
                references.filter((reference) => reference.itemtype === itemtype).map((reference) => ({
                    id: reference.id,
                    name: reference.code !== '' ? `${reference.name} - ${reference.code}` : reference.name,
                })),
                0,
            );
        };

        const loadSupplier = async () => {
            const suppliersId = valueOf('suppliers_id');
            references = [];
            info.classList.add('d-none');
            if (suppliersId === '' || suppliersId === '0') {
                fillSelect(contacts, [], 0);
                fillItemtypes();
                return;
            }

            const data = await post('supplier', {suppliers_id: suppliersId, entities_id: valueOf('entities_id')});
            if (data === null) {
                return;
            }

            fillSelect(contacts, data.contacts, contacts.dataset.value);
            references = data.references;
            info.querySelector('[data-wizard-supplier="references"]').textContent = text('references', references.length);
            info.querySelector('[data-wizard-supplier="quality"]').textContent = data.quality
                ? text('quality', formatNumber(data.quality.note).replace(/[.,]?0+$/, ''), data.quality.count)
                : text('no_quality');
            info.querySelector('[data-wizard-supplier="orders"]').textContent = text('orders', data.in_progress, data.late);
            info.classList.remove('d-none');

            // The lines of the catalog must be sold by the supplier
            lines = lines.filter((line) => line.free || references.some((reference) => reference.id === Number(line.reference_id)));
            for (const line of lines) {
                const reference = references.find((item) => item.id === Number(line.reference_id));
                if (reference) {
                    line.type_name = reference.type_name;
                    line.itemtype  = reference.itemtype;
                }
            }
            fillItemtypes();
            renderLines();
        };

        const loadBudget = async () => {
            const budgetsId = valueOf('budgets_id');
            budgetData = budgetsId !== '' && budgetsId !== '0' ? await post('budget', {budgets_id: budgetsId}) : null;
            renderBudget();
        };

        onChange('suppliers_id', loadSupplier);
        onChange('entities_id', loadSupplier);
        onChange('budgets_id', loadBudget);
        onChange('port_price', renderBudget);
        onChange('contacts_id', () => {
            contacts.dataset.value = contacts.value;
        });
        lineField('itemtype').addEventListener('change', fillReferences);
        lineField('reference').addEventListener('change', () => {
            const reference = references.find((item) => item.id === Number(lineField('reference').value));
            if (reference) {
                lineField('price').value = reference.price.toFixed(2);
            }
        });
        lineField('discount').addEventListener('input', () => {
            discountSet = true;
        });

        linesStep.querySelector('[data-wizard-line-add]').addEventListener('click', () => {
            const isFree    = lineField('itemtype').value === 'free';
            const reference = references.find((item) => item.id === Number(lineField('reference').value));
            const analytic  = lineField('analytic_id');
            const line = {
                free: isFree,
                reference_id: isFree ? 0 : reference?.id ?? 0,
                itemtype: isFree ? '' : reference?.itemtype ?? '',
                type_name: isFree ? text('free') : reference?.type_name ?? '',
                name: isFree ? lineField('name').value.trim() : reference?.name ?? '',
                quantity: Number.parseInt(lineField('quantity').value, 10),
                price: toNumber(lineField('price').value),
                discount: toNumber(lineField('discount').value),
                taxes_id: Number(lineField('taxes_id').value),
                analytic_id: analytic ? Number(analytic.value) : 0,
            };

            let error = '';
            if (!isFree && !reference) {
                error = text('line_reference');
            } else if (isFree && line.name === '') {
                error = text('line_name');
            } else if (!(line.quantity >= 1) || line.price < 0) {
                error = text('line_quantity');
            } else if (line.discount < 0 || line.discount > 100) {
                error = text('line_discount');
            } else if (analytic && analyticMandatory && line.analytic_id === 0) {
                error = text('line_analytic');
            }
            lineError.textContent = error;
            lineError.classList.toggle('d-none', error === '');
            if (error !== '') {
                return;
            }

            lines.push(line);
            lineField('quantity').value = '1';
            lineField('name').value = '';
            renderLines();
        });

        hooks.show = (index) => {
            // The global discount of the order is the default discount of the lines
            if (steps[index] === linesStep && !discountSet) {
                lineField('discount').value = toNumber(valueOf('global_discount'));
            }
            if (steps[index] === linesStep) {
                renderBudget();
            }
        };

        hooks.validate = uniqueField('order_number', 'num_order');

        hooks.summary = () => {
            const items = lines.reduce((sum, line) => sum + line.quantity, 0);
            form.querySelector('[data-wizard-lines-summary]').textContent = text('lines_summary', lines.length, items);
        };

        for (const line of lines) {
            line.free = Boolean(Number(line.free ?? 0));
            line.quantity = Number(line.quantity);
            line.price = toNumber(line.price);
            line.discount = toNumber(line.discount);
            line.taxes_id = Number(line.taxes_id || defaultTax);
        }
        renderLines();
        loadSupplier();
        loadBudget();
    };

    /* ----------------------------------------------------------- reference */

    const referenceWizard = () => {
        const specsStep  = form.querySelector('[data-wizard-specs]');
        const preset     = JSON.parse(specsStep.dataset.wizardSpecs);
        const suppliersStep = form.querySelector('[data-wizard-suppliers]');
        const body       = suppliersStep.querySelector('[data-wizard-suppliers-body]');
        const emptyRow   = suppliersStep.querySelector('[data-wizard-suppliers-empty]');
        let suppliers    = JSON.parse(suppliersStep.dataset.wizardSuppliers);

        const loadSpecifications = async () => {
            const itemtype = valueOf('itemtype');
            form.querySelector('[data-wizard-type-label]').textContent = displayOf('itemtype');
            // Type and model: the dropdowns of the chosen type of item only, the others are not sent
            form.querySelectorAll('[data-wizard-spec-for]').forEach((container) => {
                const chosen = container.dataset.wizardSpecFor === itemtype;
                container.classList.toggle('d-none', !chosen);
                container.querySelectorAll('select').forEach((select) => {
                    select.disabled = !chosen;
                });
            });

            const data     = itemtype !== '' ? await post('reference_specs', {itemtype, entities_id: valueOf('entities_id')}) : null;
            const select   = form.querySelector('[data-wizard-spec="templates_id"]');
            const options  = data?.templates ?? null;
            fillSelect(select, options ?? [], select.value !== '0' ? select.value : preset.templates_id);
            form.querySelector('[data-wizard-spec-field="templates_id"]').classList.toggle('d-none', options === null);
        };

        const existing = form.querySelector('[data-wizard-existing]');

        /** References of the chosen type of item, so that an existing one is not created again */
        const loadExisting = async () => {
            const itemtype = valueOf('itemtype');
            const data     = itemtype !== '' ? await post('reference_list', {itemtype}) : null;
            existing.classList.toggle('d-none', data === null);
            if (data === null) {
                return;
            }

            existing.querySelector('[data-wizard-existing-title]').textContent = text('existing_title', data.total);
            existing.querySelector('[data-wizard-existing-all]').href = data.url_all;
            existing.querySelector('[data-wizard-existing-empty]').classList.toggle('d-none', data.total > 0);
            existing.querySelector('.table-responsive').classList.toggle('d-none', data.total === 0);
            existing.querySelector('[data-wizard-existing-body]').replaceChildren(...data.items.map((item) => {
                const link = document.createElement('a');
                link.href = item.url;
                link.target = '_blank';
                link.textContent = item.name;
                const badge = document.createElement('span');
                badge.className = item.is_active ? 'badge bg-green-lt' : 'badge bg-secondary-lt';
                badge.textContent = text(item.is_active ? 'active' : 'inactive');
                const row = document.createElement('tr');
                row.append(cell(link), cell(item.model), cell(String(item.suppliers), 'text-end'), cell(badge));
                return row;
            }));
        };

        const renderSuppliers = () => {
            body.querySelectorAll('tr[data-wizard-supplier-row]').forEach((row) => row.remove());
            emptyRow.classList.toggle('d-none', suppliers.length > 0);
            suppliers.forEach((supplier, index) => {
                const row = document.createElement('tr');
                row.dataset.wizardSupplierRow = '';
                row.append(
                    cell(supplier.name),
                    cell(supplier.code),
                    cell(formatNumber(toNumber(supplier.price)), 'text-end'),
                    cell(removeButton(() => {
                        suppliers.splice(index, 1);
                        renderSuppliers();
                    }), 'text-end'),
                );
                for (const key of ['suppliers_id', 'name', 'code', 'price']) {
                    row.lastChild.append(hiddenInput(`suppliers[${index}][${key}]`, supplier[key]));
                }
                body.insertBefore(row, emptyRow);
            });
        };

        form.querySelector('[data-wizard-supplier-add]').addEventListener('click', () => {
            const suppliersId = valueOf('_supplier');
            if (suppliersId === '' || suppliersId === '0' || suppliers.some((supplier) => String(supplier.suppliers_id) === suppliersId)) {
                return;
            }
            const code  = form.querySelector('[data-wizard-supplier-line="code"]');
            const price = form.querySelector('[data-wizard-supplier-line="price"]');
            suppliers.push({
                suppliers_id: suppliersId,
                name: displayOf('_supplier'),
                code: code.value.trim(),
                price: toNumber(price.value),
            });
            code.value = '';
            price.value = '0';
            renderSuppliers();
        });

        onChange('itemtype', () => {
            loadSpecifications();
            loadExisting();
        });
        onChange('entities_id', loadSpecifications);

        hooks.validate = uniqueField('reference_name', 'name');

        hooks.summary = () => {
            form.querySelector('[data-wizard-suppliers-summary]').textContent = text('suppliers_summary', suppliers.length);
            const recap = form.querySelector('[data-wizard-suppliers-recap]');
            recap.replaceChildren();
            for (const supplier of suppliers) {
                const dt = document.createElement('dt');
                dt.className = 'col-5 fw-normal text-secondary';
                dt.textContent = supplier.name;
                const dd = document.createElement('dd');
                dd.className = 'col-7 mb-1';
                dd.textContent = formatNumber(toNumber(supplier.price)) + (supplier.code !== '' ? ` (${supplier.code})` : '');
                recap.append(dt, dd);
            }
        };

        renderSuppliers();
        loadSpecifications();
        loadExisting();
    };

    /* ---------------------------------------------------------------- bill */

    const billWizard = () => {
        const ordersStep = form.querySelector('[data-wizard-orders]');
        const noOrder    = ordersStep.querySelector('[data-wizard-no-order]');
        const linesStep  = form.querySelector('[data-wizard-checked]');
        const body       = linesStep.querySelector('[data-wizard-bill-lines]');
        const checkAll   = linesStep.querySelector('[data-wizard-check-all]');
        const gap        = linesStep.querySelector('[data-wizard-value-gap]');
        const valueField = element('value');
        let checked      = JSON.parse(linesStep.dataset.wizardChecked);
        let initialOrder = form.querySelector('[data-wizard-order]').dataset.wizardOrder;
        let lines        = [];
        let valueTouched = valueField.value !== '';

        const total = () => lines.filter((line) => checked.includes(line.id)).reduce(
            (sum, line) => ({ht: sum.ht + line.price, ati: sum.ati + line.price_ati}),
            {ht: 0, ati: 0},
        );

        const renderTotals = () => {
            const sum = total();
            linesStep.querySelector('[data-wizard-bill-count]').textContent = text('checked', checked.length);
            linesStep.querySelector('[data-wizard-bill-total="ht"]').textContent = formatNumber(sum.ht);
            linesStep.querySelector('[data-wizard-bill-total="ati"]').textContent = formatNumber(sum.ati);
            checkAll.checked = lines.length > 0 && checked.length === lines.length;
            if (!valueTouched && lines.length > 0) {
                valueField.value = sum.ati.toFixed(2);
            }
            const differs = lines.length > 0 && checked.length > 0 && Math.abs(toNumber(valueField.value) - sum.ati) > 0.005;
            gap.classList.toggle('d-none', !differs);
            gap.querySelector('[data-wizard-value-gap-text]').textContent = text('gap', formatNumber(toNumber(valueField.value)), formatNumber(sum.ati));
        };

        const renderLines = () => {
            body.replaceChildren();
            if (lines.length === 0) {
                const row = document.createElement('tr');
                row.append(cell(text('no_line'), 'text-secondary text-center'));
                row.firstChild.colSpan = 7;
                body.append(row);
            }
            for (const line of lines) {
                const box = document.createElement('input');
                box.type      = 'checkbox';
                box.className = 'form-check-input';
                box.name      = 'lines[]';
                box.value     = String(line.id);
                box.checked   = checked.includes(line.id);
                box.setAttribute('aria-label', line.reference);
                box.addEventListener('change', () => {
                    checked = box.checked ? [...checked, line.id] : checked.filter((id) => id !== line.id);
                    renderTotals();
                });
                const row = document.createElement('tr');
                row.append(
                    cell(box),
                    cell(line.type),
                    cell(line.reference),
                    cell(line.asset !== '' ? line.asset : text('to_link'), line.asset !== '' ? '' : 'text-secondary'),
                    cell(line.delivered),
                    cell(formatNumber(line.price), 'text-end'),
                    cell(formatNumber(line.price_ati), 'text-end'),
                );
                body.append(row);
            }
            renderTotals();
        };

        const orderChanged = async () => {
            const ordersId = valueOf('plugin_order_orders_id');
            const hasOrder = ordersId !== '' && ordersId !== '0';
            form.querySelector('[data-wizard-bill-entity]')?.classList.toggle('d-none', hasOrder);
            form.querySelector('[data-wizard-no-order-info]').classList.toggle('d-none', hasOrder);
            linesStep.querySelector('[data-wizard-bill-table]').classList.toggle('d-none', !hasOrder);
            form.querySelector('[data-wizard-order-label]').textContent = hasOrder ? displayOf('plugin_order_orders_id') : '';
            lines = hasOrder ? await post('bill_lines', {orders_id: ordersId}) ?? [] : [];
            // Every item is billed by default, except those unchecked before an error
            const ids = lines.map((line) => line.id);
            checked = checked.filter((id) => ids.includes(id));
            if (checked.length === 0) {
                checked = ids;
            }
            renderLines();
        };

        const loadOrders = async () => {
            ordersStep.querySelectorAll('[data-wizard-order-card]').forEach((card) => card.remove());
            const suppliersId = valueOf('suppliers_id');
            const orders = suppliersId !== '' && suppliersId !== '0' ? await post('bill_orders', {suppliers_id: suppliersId}) ?? [] : [];
            for (const order of orders) {
                const label = noOrder.cloneNode(true);
                label.removeAttribute('data-wizard-no-order');
                label.dataset.wizardOrderCard = '';
                const input = label.querySelector('input');
                input.value   = String(order.id);
                input.checked = String(order.id) === String(initialOrder);
                label.querySelector('i').className = 'ti ti-shopping-cart';
                label.querySelector('.fw-bold').textContent = order.num_order !== '' ? `${order.num_order} - ${order.name}` : order.name;
                const detail = label.querySelector('.text-secondary');
                detail.textContent = ` ${text('order_detail', order.items, formatNumber(order.total))}`;
                const badge = document.createElement('span');
                badge.className = `badge bg-${order.color}-lt me-1`;
                badge.textContent = order.state;
                detail.prepend(badge);
                ordersStep.insertBefore(label, noOrder);
            }
            if (![...ordersStep.querySelectorAll('input')].some((input) => input.checked)) {
                noOrder.querySelector('input').checked = true;
            }
            initialOrder = valueOf('plugin_order_orders_id');
            orderChanged();
        };

        valueField.addEventListener('input', () => {
            valueTouched = true;
            renderTotals();
        });
        linesStep.querySelector('[data-wizard-use-total]').addEventListener('click', () => {
            valueField.value = total().ati.toFixed(2);
            renderTotals();
        });
        checkAll.addEventListener('change', () => {
            checked = checkAll.checked ? lines.map((line) => line.id) : [];
            renderLines();
        });
        onChange('suppliers_id', () => {
            initialOrder = '0';
            loadOrders();
        });
        onChange('plugin_order_orders_id', orderChanged);

        hooks.summary = () => {
            form.querySelector('[data-wizard-value="_billed"]').textContent = valueOf('plugin_order_orders_id') !== '0'
                ? text('checked', checked.length)
                : text('none');
            form.querySelector('[data-wizard-value="value"]').textContent = formatNumber(toNumber(valueField.value));
        };

        loadOrders();
    };

    ({order: orderWizard, reference: referenceWizard, bill: billWizard})[type]?.();
    show(Number(form.dataset.orderWizardStep) || 0);
};

const wizardForm = document.querySelector('form[data-order-wizard]');
if (wizardForm) {
    initWizard(wizardForm);
}
