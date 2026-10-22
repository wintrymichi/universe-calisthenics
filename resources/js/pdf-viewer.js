// La build "legacy" funziona anche sui browser di qualche anno fa (per esempio iPhone non aggiornati).
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist/legacy/build/pdf.min.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

/*
 * Visualizzatore della scheda in PDF nell'area clienti. Disegna le pagine con PDF.js, così la
 * scheda si sfoglia nella pagina anche sui telefoni, dove il browser non mostra i PDF incorporati.
 * Il pulsante «Scarica il PDF» funziona comunque, anche senza JavaScript.
 */

GlobalWorkerOptions.workerSrc = workerUrl;

const ZOOMS = [1, 1.25, 1.5, 2, 3];
// Oltre questa superficie i telefoni rifiutano di disegnare il canvas.
const MAX_CANVAS_PIXELS = 16_000_000;

const setup = async (viewer) => {
    const section = viewer.closest('.plan-pdf');
    const status = viewer.querySelector('[data-pdf-status]');
    const zoomBox = section.querySelector('[data-pdf-zoom]');
    const zoomLabel = section.querySelector('[data-pdf-zoom-level]');
    const zoomOut = section.querySelector('[data-pdf-zoom-out]');
    const zoomIn = section.querySelector('[data-pdf-zoom-in]');

    status.textContent = 'Caricamento della scheda…';
    viewer.setAttribute('aria-busy', 'true');

    let pdf;

    try {
        pdf = await getDocument({
            url: viewer.dataset.src,
            isEvalSupported: false,
            enableXfa: false,
            disableRange: true,
            disableAutoFetch: true,
        }).promise;
    } catch {
        status.textContent = 'Non riesco a mostrare la scheda qui. Usa «Scarica il PDF» per aprirla.';
        viewer.removeAttribute('aria-busy');
        return;
    }

    const pagesBox = document.createElement('div');
    pagesBox.className = 'plan-pdf__pages';

    const pages = [];

    for (let number = 1; number <= pdf.numPages; number++) {
        const page = await pdf.getPage(number);
        const base = page.getViewport({ scale: 1 });
        const box = document.createElement('div');
        box.className = 'plan-pdf__page';
        box.style.aspectRatio = `${base.width} / ${base.height}`;
        box.setAttribute('role', 'img');
        box.setAttribute('aria-label', `Pagina ${number} di ${pdf.numPages}`);
        pagesBox.append(box);
        pages.push({ page, base, box, canvas: null, width: 0, task: null, visible: false });
    }

    status.remove();
    viewer.append(pagesBox);
    viewer.removeAttribute('aria-busy');

    const render = async (item) => {
        const width = item.box.clientWidth;

        if (!width || (item.canvas && item.width === width)) {
            return;
        }

        item.task?.cancel();
        item.width = width;

        const ratio = Math.min(window.devicePixelRatio || 1, 3);
        let scale = (width / item.base.width) * ratio;
        const pixels = item.base.width * item.base.height * scale * scale;

        if (pixels > MAX_CANVAS_PIXELS) {
            scale *= Math.sqrt(MAX_CANVAS_PIXELS / pixels);
        }

        const viewport = item.page.getViewport({ scale });
        const canvas = document.createElement('canvas');
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);

        item.task = item.page.render({ canvas, canvasContext: canvas.getContext('2d'), viewport });

        try {
            await item.task.promise;
        } catch {
            // Un disegno annullato perché la pagina è cambiata di larghezza: ci pensa il successivo.
            return;
        }

        // Il canvas nuovo prende il posto del vecchio solo quando è pronto: niente pagine bianche mentre si ingrandisce.
        item.canvas?.remove();
        item.canvas = canvas;
        item.box.append(canvas);
    };

    // Si disegnano solo le pagine vicine allo schermo: una scheda lunga non blocca il telefono.
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            const item = pages.find((p) => p.box === entry.target);
            item.visible = entry.isIntersecting;

            if (item.visible) {
                render(item);
            }
        }
    }, { rootMargin: '600px 0px' });

    pages.forEach((item) => observer.observe(item.box));

    let resizeTimer;
    const rerenderVisible = () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => pages.filter((p) => p.visible).forEach(render), 150);
    };

    new ResizeObserver(rerenderVisible).observe(pagesBox);

    let zoom = 0;
    const applyZoom = () => {
        pagesBox.style.setProperty('--pdf-zoom', ZOOMS[zoom]);
        zoomLabel.textContent = `${Math.round(ZOOMS[zoom] * 100)}%`;
        zoomOut.disabled = zoom === 0;
        zoomIn.disabled = zoom === ZOOMS.length - 1;
        rerenderVisible();
    };

    zoomOut.addEventListener('click', () => {
        zoom = Math.max(0, zoom - 1);
        applyZoom();
    });

    zoomIn.addEventListener('click', () => {
        zoom = Math.min(ZOOMS.length - 1, zoom + 1);
        applyZoom();
    });

    zoomBox.hidden = false;
    applyZoom();
};

document.querySelectorAll('[data-pdf-viewer]').forEach(setup);
