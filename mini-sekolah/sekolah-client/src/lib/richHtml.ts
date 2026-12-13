const ALLOWED_TAGS = new Set([
  'p',
  'br',
  'strong',
  'b',
  'em',
  'i',
  'u',
  's',
  'ul',
  'ol',
  'li',
  'blockquote',
  'sub',
  'sup',
  'span',
  'div',
  'img',
]);

const SAFE_IMG_SRC = /^(\/api\/public\/question-media\/[A-Za-z0-9._-]+|https?:\/\/[^\s"'<>]+)$/i;

const ALLOWED_IMG_CLASSES = new Set([
  'q-img-left',
  'q-img-right',
  'q-img-inline',
  'q-img-block',
  'q-img-sm',
  'q-img-md',
  'q-img-lg',
]);

const ALLOWED_SPAN_CLASSES = new Set(['q-frac', 'q-frac-num', 'q-frac-den']);

function escapeHtml(text: string): string {
  return text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function cleanNode(node: Node, doc: Document): Node | null {
  if (node.nodeType === Node.TEXT_NODE) {
    return doc.createTextNode(node.textContent || '');
  }
  if (node.nodeType !== Node.ELEMENT_NODE) {
    return null;
  }

  const el = node as Element;
  const tag = el.tagName.toLowerCase();

  if (tag === 'script' || tag === 'style' || tag === 'iframe' || tag === 'object') {
    return null;
  }

  if (!ALLOWED_TAGS.has(tag)) {
    const frag = doc.createDocumentFragment();
    el.childNodes.forEach((child) => {
      const cleaned = cleanNode(child, doc);
      if (cleaned) frag.appendChild(cleaned);
    });
    return frag;
  }

  const cleanEl = doc.createElement(tag);
  if (tag === 'img') {
    const src = (el.getAttribute('src') || '').trim();
    if (!SAFE_IMG_SRC.test(src)) return null;
    cleanEl.setAttribute('src', src);
    cleanEl.setAttribute('alt', (el.getAttribute('alt') || 'Gambar soal').slice(0, 120));
    const safeClasses = (el.getAttribute('class') || '')
      .split(/\s+/)
      .filter((c) => ALLOWED_IMG_CLASSES.has(c));
    if (safeClasses.length) {
      cleanEl.setAttribute('class', safeClasses.join(' '));
    }
    return cleanEl;
  }

  if (tag === 'span') {
    const safeSpanClasses = (el.getAttribute('class') || '')
      .split(/\s+/)
      .filter((c) => ALLOWED_SPAN_CLASSES.has(c));
    if (safeSpanClasses.length) {
      cleanEl.setAttribute('class', safeSpanClasses.join(' '));
    }
  }

  el.childNodes.forEach((child) => {
    const cleaned = cleanNode(child, doc);
    if (cleaned) cleanEl.appendChild(cleaned);
  });

  return cleanEl;
}

export function sanitizeRichHtml(raw?: string | null): string {
  const value = String(raw || '').trim();
  if (!value) return '';

  if (typeof DOMParser === 'undefined') {
    return escapeHtml(value).replace(/\n/g, '<br>');
  }

  // Convert plain-text newlines cleanly if input does not look like HTML tags
  const normalized = /<[a-z][\s\S]*>/i.test(value)
    ? value
    : escapeHtml(value).replace(/\r?\n/g, '<br>');

  const parser = new DOMParser();
  const parsed = parser.parseFromString(`<div>${normalized}</div>`, 'text/html');
  const root = parsed.body.firstElementChild;
  if (!root) return '';

  const outDoc = parsed;
  const container = outDoc.createElement('div');
  root.childNodes.forEach((child) => {
    const cleaned = cleanNode(child, outDoc);
    if (cleaned) container.appendChild(cleaned);
  });
  return container.innerHTML;
}

export function richHtmlToPlain(raw?: string | null): string {
  const value = String(raw || '').trim();
  if (!value) return '';

  if (typeof DOMParser === 'undefined') {
    return value.replace(/<img[^>]*>/gi, ' [Gambar] ').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
  }

  const parser = new DOMParser();
  const parsed = parser.parseFromString(`<div>${value}</div>`, 'text/html');
  const root = parsed.body.firstElementChild;
  if (!root) return '';

  root.querySelectorAll('.q-frac').forEach((frac) => {
    const num = frac.querySelector('.q-frac-num')?.textContent?.trim() || '';
    const den = frac.querySelector('.q-frac-den')?.textContent?.trim() || '';
    frac.replaceWith(parsed.createTextNode(den ? `${num}/${den}` : num));
  });

  root.querySelectorAll('img').forEach((img) => {
    img.replaceWith(parsed.createTextNode(' [Gambar] '));
  });

  return (root.textContent || '').replace(/\s+/g, ' ').trim();
}

export function hasRichContent(raw?: string | null): boolean {
  const value = String(raw || '').trim();
  if (!value) return false;
  if (/<img\b[^>]*src=/i.test(value)) return true;
  return richHtmlToPlain(value).length > 0;
}
