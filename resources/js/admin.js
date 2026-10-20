import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

/*
 * Pannello di gestione. Tutto funziona anche senza JavaScript; qui ci sono solo
 * la conferma prima delle azioni delicate, l'avviso per le modifiche non salvate
 * e l'editor di testo al posto del campo HTML.
 */

// Sul telefono il menu scorre in orizzontale: si porta in vista la voce della pagina aperta.
document.querySelector('.admin-nav [aria-current="page"]')?.scrollIntoView({ block: 'nearest', inline: 'center' });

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
