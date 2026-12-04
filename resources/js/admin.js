import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

/*
 * Pannello di gestione. Tutto funziona anche senza JavaScript; qui ci sono solo
 * la conferma prima delle azioni delicate, l'avviso per le modifiche non salvate,
 * la sessione tenuta aperta mentre si scrive, l'editor di testo al posto del campo HTML
 * e i valori proposti nel modulo dell'abbonamento.
 */

document.addEventListener('submit', (event) => {
    const form = event.target;
    const message = event.submitter?.dataset.confirm || form.dataset.confirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Chi lascia la pagina con un modulo di modifica non salvato riceve un avviso dal browser.
const dirtyForms = new Set();

const markDirty = (event) => {
    const form = event.target.closest?.('form.form');

    if (form) {
        dirtyForms.add(form);
    }
};

document.addEventListener('input', markDirty);
document.addEventListener('change', markDirty);

document.addEventListener('submit', (event) => {
    if (!event.defaultPrevented) {
        dirtyForms.delete(event.target);
    }
});

window.addEventListener('beforeunload', (event) => {
    if (dirtyForms.size > 0) {
        event.preventDefault();
        event.returnValue = '';
    }
});

/*
 * Dopo 30 minuti senza richieste la sessione scade e il salvataggio porterebbe alla pagina
 * di accesso, perdendo le modifiche. Mentre si scrive in un modulo il pannello avvisa il
 * server (al massimo ogni 5 minuti); se per 25 minuti non succede nulla, compare un avviso.
 */
const keepAliveUrl = document.body.dataset.keepAlive;
const idleLimit = Number(document.body.dataset.idleMinutes || 30) * 60 * 1000;
const sessionWarning = document.getElementById('avviso-sessione');
const PING_EVERY = 5 * 60 * 1000;
const WARN_BEFORE = 5 * 60 * 1000;
let lastContact = Date.now();
let lastAttempt = 0;

const showSessionWarning = (text) => {
    if (sessionWarning && sessionWarning.textContent !== text) {
        sessionWarning.textContent = text;
        sessionWarning.hidden = false;
    }
};

const hideSessionWarning = () => {
    if (sessionWarning) {
        sessionWarning.hidden = true;
        sessionWarning.textContent = '';
    }
};

const checkSession = () => {
    if (dirtyForms.size === 0) {
        return;
    }

    const idle = Date.now() - lastContact;

    if (idle >= idleLimit) {
        showSessionWarning('La sessione potrebbe essere scaduta: se salvi ora le modifiche andranno perse. Copia quello che hai scritto, ricarica la pagina e accedi di nuovo.');
    } else if (idle >= idleLimit - WARN_BEFORE) {
        showSessionWarning('Tra pochi minuti la sessione scade per inattività. Salva adesso, oppure continua a scrivere per restare collegato.');
    }
};

const keepAlive = (form) => {
    const now = Date.now();

    if (!keepAliveUrl || now - lastContact < PING_EVERY || now - lastAttempt < 30 * 1000) {
        return;
    }

    lastAttempt = now;
    fetch(keepAliveUrl, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value ?? '', Accept: 'application/json' },
        credentials: 'same-origin',
        redirect: 'manual',
    })
        .then((response) => {
            if (response.status === 204) {
                lastContact = Date.now();
                hideSessionWarning();
            } else {
                // Rimandato alla pagina di accesso o token non più valido: la sessione è già chiusa.
                lastContact = 0;
                checkSession();
            }
        })
        .catch(() => {});
};

document.addEventListener('input', (event) => {
    const form = event.target.closest?.('form.form');

    if (form) {
        keepAlive(form);
    }
});

if (keepAliveUrl) {
    window.setInterval(checkSession, 30 * 1000);
}

const safeLink = (url) => /^(https?:\/\/[^\s]+|mailto:[^\s]+|tel:[+0-9 ().-]+|\/(?![/\\])[^\s]*)$/i.test(url);

const tools = [
    {
        label: 'Titoletto',
        run: (editor) => editor.chain().focus().toggleHeading({ level: 3 }).run(),
        active: (editor) => editor.isActive('heading', { level: 3 }),
    },
    {
        label: 'Grassetto',
        run: (editor) => editor.chain().focus().toggleBold().run(),
        active: (editor) => editor.isActive('bold'),
    },
    {
        label: 'Corsivo',
        run: (editor) => editor.chain().focus().toggleItalic().run(),
        active: (editor) => editor.isActive('italic'),
    },
    {
        label: 'Elenco',
        run: (editor) => editor.chain().focus().toggleBulletList().run(),
        active: (editor) => editor.isActive('bulletList'),
    },
    {
        label: 'Elenco numerato',
        run: (editor) => editor.chain().focus().toggleOrderedList().run(),
        active: (editor) => editor.isActive('orderedList'),
    },
    {
        label: 'Citazione',
        run: (editor) => editor.chain().focus().toggleBlockquote().run(),
        active: (editor) => editor.isActive('blockquote'),
    },
    {
        label: 'Link',
        run: (editor) => {
            const current = editor.getAttributes('link').href || '';
            const answer = window.prompt('Indirizzo del link: https://..., /pagina-del-sito, mailto:... o tel:...\nLascia vuoto per togliere il link.', current);

            if (answer === null) {
                return;
            }

            const url = answer.trim();

            if (url === '') {
                editor.chain().focus().extendMarkRange('link').unsetLink().run();
            } else if (safeLink(url)) {
                editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
            } else {
                window.alert('Questo indirizzo non è valido. Usa https://..., /pagina-del-sito, mailto:... o tel:...');
            }
        },
        active: (editor) => editor.isActive('link'),
    },
    {
        label: 'Annulla',
        run: (editor) => editor.chain().focus().undo().run(),
        active: () => false,
    },
];

document.querySelectorAll('textarea[data-richtext]').forEach((textarea) => {
    const wrapper = document.createElement('div');
    const toolbar = document.createElement('div');
    const area = document.createElement('div');

    wrapper.className = 'richtext';
    toolbar.className = 'richtext__toolbar';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', 'Formattazione del testo');
    wrapper.append(toolbar, area);
    textarea.after(wrapper);
    textarea.hidden = true;
    textarea.removeAttribute('required');

    const labelId = textarea.dataset.labelId;

    const editor = new Editor({
        element: area,
        injectCSS: false,
        content: textarea.value,
        extensions: [
            StarterKit.configure({
                heading: { levels: [3, 4] },
                code: false,
                codeBlock: false,
                horizontalRule: false,
                strike: false,
                underline: false,
                link: {
                    openOnClick: false,
                    autolink: true,
                    protocols: ['mailto', 'tel'],
                    HTMLAttributes: { rel: 'noopener noreferrer', target: null },
                },
            }),
        ],
        editorProps: {
            attributes: {
                role: 'textbox',
                'aria-multiline': 'true',
                ...(labelId ? { 'aria-labelledby': labelId } : {}),
            },
        },
        onUpdate: ({ editor: instance }) => {
            textarea.value = instance.isEmpty ? '' : instance.getHTML();
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        },
    });

    const buttons = tools.map((tool) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = tool.label;
        button.setAttribute('aria-pressed', 'false');
        button.addEventListener('click', () => tool.run(editor));
        toolbar.append(button);

        return { button, tool };
    });

    const refresh = () => {
        buttons.forEach(({ button, tool }) => button.setAttribute('aria-pressed', tool.active(editor) ? 'true' : 'false'));
    };

    editor.on('selectionUpdate', refresh);
    editor.on('transaction', refresh);
});

/*
 * Abbonamento di un cliente: il numero di entrate si vede solo per gli abbonamenti a entrate.
 * Scegliendo un piano il modulo propone tipo, entrate e data di fine dalla sua «Durata»
 * («20 ingressi», «12 mesi»); i valori restano modificabili.
 */
const isoDate = (date) => [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
].join('-');

// L'abbonamento vale fino al giorno prima della stessa data: dal 15.01 per 1 mese → 14.02.
// Se quel giorno nel mese di arrivo non esiste, vale fino all'ultimo del mese: dal 31.01 → 28/29.02.
const endDate = (startValue, months, days) => {
    const [year, month, day] = startValue.split('-').map(Number);
    let end;

    if (months) {
        const last = new Date(year, month - 1 + months + 1, 0).getDate();

        if (day > last) {
            return isoDate(new Date(year, month - 1 + months, last));
        }

        end = new Date(year, month - 1 + months, day);
    } else {
        end = new Date(year, month - 1, day + days);
    }

    end.setDate(end.getDate() - 1);

    return isoDate(end);
};

document.querySelectorAll('[data-membership-fields]').forEach((box) => {
    const plan = box.querySelector('[data-membership-plan]');
    const kind = box.querySelector('[data-membership-kind]');
    const start = box.querySelector('[data-membership-start]');
    const end = box.querySelector('[data-membership-end]');
    const entryFields = box.querySelectorAll('[data-membership-only]');
    const entries = box.querySelector('[data-membership-only] input');
    let proposedEnd = null;

    const showFields = () => {
        if (kind) {
            entryFields.forEach((field) => {
                field.hidden = field.dataset.membershipOnly !== kind.value;
            });
        }
    };

    const proposeEnd = () => {
        const option = plan?.selectedOptions[0];
        const months = Number(option?.dataset.months || 0);
        const days = Number(option?.dataset.days || 0);

        // Si propone solo se la data di fine è vuota o l'aveva proposta il modulo stesso.
        if (!start?.value || !end || (!months && !days) || (end.value && end.value !== proposedEnd)) {
            return;
        }

        proposedEnd = endDate(start.value, months, days);
        end.value = proposedEnd;
    };

    plan?.addEventListener('change', () => {
        const option = plan.selectedOptions[0];

        if (kind && option?.dataset.kind) {
            kind.value = option.dataset.kind;
        }

        if (entries && option?.dataset.entries) {
            entries.value = option.dataset.entries;
        }

        if (end && end.value === proposedEnd) {
            end.value = '';
            proposedEnd = null;
        }

        showFields();
        proposeEnd();
    });

    kind?.addEventListener('change', showFields);
    start?.addEventListener('change', () => {
        if (end && end.value === proposedEnd) {
            end.value = '';
            proposedEnd = null;
            proposeEnd();
        }
    });

    showFields();
});

/*
 * Caricamento di molte foto: invece di un'unica richiesta (che supererebbe il limite di
 * dimensione del server e farebbe perdere tutto) il pannello manda una foto alla volta e
 * mostra a che punto è. Senza JavaScript il modulo funziona lo stesso, con meno foto per volta.
 */
document.querySelectorAll('form[data-upload-one-by-one]').forEach((form) => {
    const input = form.querySelector('input[type="file"][name="files[]"]');
    const status = form.querySelector('[data-upload-status]');
    const button = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', async (event) => {
        const files = Array.from(input?.files || []);

        if (event.defaultPrevented || files.length < 2 || !window.fetch || !window.FormData) {
            return;
        }

        event.preventDefault();
        dirtyForms.delete(form);
        button.disabled = true;
        status.hidden = false;

        const token = form.querySelector('input[name="_token"]').value;
        const alt = form.querySelector('input[name="alt"]')?.value || '';
        const failed = [];
        let done = 0;

        const send = async (file) => {
            for (let attempt = 0; attempt < 5; attempt++) {
                const body = new FormData();
                body.append('_token', token);
                body.append('alt', alt);
                body.append('files[]', file);

                const response = await fetch(form.action, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (response.status === 429) {
                    // Troppe foto in un minuto: si aspetta quanto chiede il server e si riprova.
                    const wait = Number(response.headers.get('Retry-After')) || 20;
                    status.textContent = `Pausa di ${wait} secondi per non sovraccaricare il server…`;
                    await new Promise((resolve) => setTimeout(resolve, wait * 1000));
                    continue;
                }

                if (response.ok) {
                    return null;
                }

                if (response.status === 419 || response.status === 401) {
                    throw new Error('La sessione è scaduta: ricarica la pagina, accedi di nuovo e carica le foto rimaste.');
                }

                const data = await response.json().catch(() => null);
                const message = data?.errors ? Object.values(data.errors).flat()[0] : null;

                return message || (response.status === 413 ? 'file troppo grande per il server' : `errore ${response.status}`);
            }

            return 'il server è occupato, riprova più tardi';
        };

        try {
            for (const file of files) {
                status.textContent = `Carico la foto ${done + failed.length + 1} di ${files.length}: ${file.name}…`;
                const error = await send(file);

                if (error) {
                    failed.push(`${file.name}: ${error}`);
                } else {
                    done++;
                }
            }
        } catch (error) {
            failed.push(error.message);
        }

        if (failed.length === 0) {
            status.textContent = `${done} foto caricate.`;
            window.location.assign(form.action);

            return;
        }

        status.textContent = `${done} foto caricate, ${failed.length} non caricate: ${failed.join(' · ')}`;
        button.disabled = false;
        const reload = document.createElement('a');
        reload.href = form.action;
        reload.textContent = ' Aggiorna la pagina per vedere le foto caricate.';
        status.append(reload);
    });
});
