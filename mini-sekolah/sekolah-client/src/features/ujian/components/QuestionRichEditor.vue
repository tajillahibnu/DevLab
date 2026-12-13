<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import {
  AlignCenter,
  AlignLeft,
  AlignRight,
  Bold,
  ImagePlus,
  Italic,
  List,
  ListOrdered,
  RemoveFormatting,
  Sigma,
  Subscript,
  Superscript,
  Trash2,
  Type,
  Underline,
} from 'lucide-vue-next';
import { apiFetch } from '@/lib/api';
import { sanitizeRichHtml } from '@/lib/richHtml';

type ImgAlign = 'q-img-left' | 'q-img-right' | 'q-img-inline' | 'q-img-block';
type ImgSize = 'q-img-sm' | 'q-img-md' | 'q-img-lg';

const ALIGN_CLASSES: ImgAlign[] = ['q-img-left', 'q-img-right', 'q-img-inline', 'q-img-block'];
const SIZE_CLASSES: ImgSize[] = ['q-img-sm', 'q-img-md', 'q-img-lg'];

const SYMBOL_GROUPS = [
  {
    label: 'Operasi & Perbandingan',
    items: ['×', '÷', '±', '≈', '≠', '≤', '≥', '<', '>', '°', '%', '‰'],
  },
  {
    label: 'Pecahan, Akar & Geometri',
    items: ['½', '⅓', '⅔', '¼', '¾', '⅕', '⅖', '√', '∛', 'π', 'Δ', '∠', '⊥', '∥', '△', '□', '○', '∞', '∑'],
  },
  {
    label: 'Sains (IPA) & Panah',
    items: ['°C', '°F', 'Ω', 'μ', 'α', 'β', 'γ', '→', '←', '↔', '⇌', '↑', '↓'],
  },
];

const props = withDefaults(
  defineProps<{
    modelValue: string;
    label?: string;
    placeholder?: string;
    minHeight?: number;
    autofocus?: boolean;
    compact?: boolean;
    borderless?: boolean;
  }>(),
  {
    label: '',
    placeholder: 'Tulis teks, rumus, atau unggah gambar...',
    minHeight: 60,
    autofocus: false,
    compact: false,
    borderless: false,
  },
);

const emit = defineEmits<{
  'update:modelValue': [value: string];
}>();

const editorRef = ref<HTMLDivElement | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const uploadError = ref('');
const isFocused = ref(false);
const showFormulaPicker = ref(false);

const selectedImg = ref<HTMLImageElement | null>(null);
const selectedAlign = ref<ImgAlign>('q-img-left');
const selectedSize = ref<ImgSize>('q-img-md');
let savedRange: Range | null = null;

function clearSelectedVisual() {
  editorRef.value?.querySelectorAll('img.is-img-selected').forEach((el) => el.classList.remove('is-img-selected'));
}

function selectImageElement(img: HTMLImageElement | null) {
  clearSelectedVisual();
  selectedImg.value = img;
  if (!img) return;
  img.classList.add('is-img-selected');
  selectedAlign.value = ALIGN_CLASSES.find((cls) => img.classList.contains(cls)) || 'q-img-inline';
  selectedSize.value = SIZE_CLASSES.find((cls) => img.classList.contains(cls)) || 'q-img-md';
}

function saveSelection() {
  const el = editorRef.value;
  const sel = window.getSelection();
  if (!el || !sel || sel.rangeCount === 0) return;
  const range = sel.getRangeAt(0);
  if (el.contains(range.commonAncestorContainer)) {
    savedRange = range.cloneRange();
  }
}

function restoreSelection() {
  const el = editorRef.value;
  if (!el) return;
  el.focus();
  if (!savedRange) return;
  const sel = window.getSelection();
  if (sel) {
    sel.removeAllRanges();
    sel.addRange(savedRange);
  }
}

function syncFromProp(val: string) {
  const el = editorRef.value;
  if (!el) return;
  const clean = sanitizeRichHtml(val);
  if (el.innerHTML !== clean) {
    el.innerHTML = clean;
    selectedImg.value = null;
  }
}

onMounted(() => {
  syncFromProp(props.modelValue);
  if (props.autofocus) {
    editorRef.value?.focus();
  }
});

watch(
  () => props.modelValue,
  (next) => {
    if (!isFocused.value) {
      syncFromProp(next);
    }
  },
);

function emitCurrentHtml() {
  const el = editorRef.value;
  if (!el) return;
  const clean = sanitizeRichHtml(el.innerHTML);
  emit('update:modelValue', clean);
}

function runFormat(cmd: string) {
  restoreSelection();
  document.execCommand(cmd, false);
  saveSelection();
  emitCurrentHtml();
}

function clearFormat() {
  restoreSelection();
  document.execCommand('removeFormat', false);
  saveSelection();
  emitCurrentHtml();
}

function insertNodeAtSelection(node: Node) {
  const el = editorRef.value;
  if (!el) return;
  restoreSelection();

  const sel = window.getSelection();
  if (sel && sel.rangeCount > 0 && el.contains(sel.getRangeAt(0).commonAncestorContainer)) {
    const range = sel.getRangeAt(0);
    range.deleteContents();
    range.insertNode(node);
    range.setStartAfter(node);
    range.collapse(true);
    sel.removeAllRanges();
    sel.addRange(range);
    savedRange = range.cloneRange();
  } else {
    el.appendChild(node);
  }
  emitCurrentHtml();
}

function insertSymbol(sym: string) {
  const textNode = document.createTextNode(sym);
  insertNodeAtSelection(textNode);
  showFormulaPicker.value = false;
}

function insertStackedFraction() {
  const el = editorRef.value;
  if (!el) return;
  restoreSelection();

  const frac = document.createElement('span');
  frac.className = 'q-frac';
  const num = document.createElement('span');
  num.className = 'q-frac-num';
  num.textContent = 'a';
  const den = document.createElement('span');
  den.className = 'q-frac-den';
  den.textContent = 'b';
  frac.appendChild(num);
  frac.appendChild(den);

  const frag = document.createDocumentFragment();
  frag.appendChild(frac);
  const space = document.createTextNode('\u00A0');
  frag.appendChild(space);

  const sel = window.getSelection();
  if (sel && sel.rangeCount > 0 && el.contains(sel.getRangeAt(0).commonAncestorContainer)) {
    const range = sel.getRangeAt(0);
    range.deleteContents();
    range.insertNode(frag);
    const numRange = document.createRange();
    numRange.selectNodeContents(num);
    sel.removeAllRanges();
    sel.addRange(numRange);
    savedRange = numRange.cloneRange();
  } else {
    el.appendChild(frag);
  }

  showFormulaPicker.value = false;
  emitCurrentHtml();
}

function triggerImagePicker() {
  uploadError.value = '';
  saveSelection();
  fileInputRef.value?.click();
}

function insertImageAtCursor(url: string) {
  const el = editorRef.value;
  if (!el) return;
  restoreSelection();

  const img = document.createElement('img');
  img.src = url;
  img.alt = 'Gambar soal';
  img.className = props.compact ? 'q-img-left q-img-sm' : 'q-img-left q-img-md';

  const sel = window.getSelection();
  if (sel && sel.rangeCount > 0 && el.contains(sel.getRangeAt(0).commonAncestorContainer)) {
    const range = sel.getRangeAt(0);
    range.deleteContents();
    range.insertNode(img);
    range.setStartAfter(img);
    range.collapse(true);
    sel.removeAllRanges();
    sel.addRange(range);
  } else if (el.firstChild) {
    el.insertBefore(img, el.firstChild);
  } else {
    el.appendChild(img);
  }

  selectImageElement(img);
  emitCurrentHtml();
}

function setSelectedAlign(align: ImgAlign) {
  const img = selectedImg.value;
  if (!img) return;
  ALIGN_CLASSES.forEach((cls) => img.classList.remove(cls));
  img.classList.add(align);
  selectedAlign.value = align;
  emitCurrentHtml();
}

function setSelectedSize(size: ImgSize) {
  const img = selectedImg.value;
  if (!img) return;
  SIZE_CLASSES.forEach((cls) => img.classList.remove(cls));
  img.classList.add(size);
  selectedSize.value = size;
  emitCurrentHtml();
}

function removeSelectedImage() {
  const img = selectedImg.value;
  if (!img) return;
  img.remove();
  selectedImg.value = null;
  emitCurrentHtml();
}

function handleEditorClick(ev: MouseEvent) {
  saveSelection();
  const target = ev.target as HTMLElement | null;
  if (target && target.tagName === 'IMG') {
    selectImageElement(target as HTMLImageElement);
  } else if (selectedImg.value) {
    selectImageElement(null);
  }
}

async function uploadImageFile(file: File) {
  uploading.value = true;
  uploadError.value = '';
  try {
    const formData = new FormData();
    formData.append('image', file);
    const res = await apiFetch<{ url: string }>('/api/academic/question-media', {
      method: 'POST',
      body: formData,
    });
    if (res?.url) {
      insertImageAtCursor(res.url);
    }
  } catch (err: any) {
    uploadError.value = err?.message || 'Gagal mengunggah gambar.';
  } finally {
    uploading.value = false;
  }
}

function handleFileSelect(ev: Event) {
  const input = ev.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (file) {
    void uploadImageFile(file);
  }
}

function handlePaste(ev: ClipboardEvent) {
  const items = ev.clipboardData?.items;
  if (!items) return;
  for (const item of items) {
    if (item.type.startsWith('image/')) {
      const file = item.getAsFile();
      if (file) {
        ev.preventDefault();
        void uploadImageFile(file);
        return;
      }
    }
  }
}

function handleBlur() {
  saveSelection();
  isFocused.value = false;
  emitCurrentHtml();
}
</script>

<template>
  <div class="q-rich-shell" :class="{ 'is-focused': isFocused, 'is-compact': compact, 'is-borderless': borderless }">
    <div class="q-rich-toolbar">
      <div v-if="label || $slots['toolbar-badge']" class="q-toolbar-label-wrap">
        <span v-if="label" class="q-toolbar-label">{{ label }}</span>
        <slot name="toolbar-badge" />
      </div>
      <button type="button" class="q-tool-btn" title="Tebal (Bold)" @mousedown.prevent="runFormat('bold')">
        <Bold :size="14" />
      </button>
      <button type="button" class="q-tool-btn" title="Miring (Italic)" @mousedown.prevent="runFormat('italic')">
        <Italic :size="14" />
      </button>
      <button type="button" class="q-tool-btn" title="Garis Bawah (Underline)" @mousedown.prevent="runFormat('underline')">
        <Underline :size="14" />
      </button>
      <button type="button" class="q-tool-btn" title="Pangkat Atas (contoh: x², cm³)" @mousedown.prevent="runFormat('superscript')">
        <Superscript :size="14" />
      </button>
      <button type="button" class="q-tool-btn" title="Indeks Bawah (contoh: H₂O, CO₂)" @mousedown.prevent="runFormat('subscript')">
        <Subscript :size="14" />
      </button>
      <template v-if="!compact">
        <span class="q-tool-sep" />
        <button type="button" class="q-tool-btn" title="Daftar Poin" @mousedown.prevent="runFormat('insertUnorderedList')">
          <List :size="14" />
        </button>
        <button type="button" class="q-tool-btn" title="Daftar Bernomor" @mousedown.prevent="runFormat('insertOrderedList')">
          <ListOrdered :size="14" />
        </button>
      </template>
      <button type="button" class="q-tool-btn" title="Hapus Format" @mousedown.prevent="clearFormat">
        <RemoveFormatting :size="14" />
      </button>
      <span class="q-tool-sep" />
      <button
        type="button"
        class="q-tool-formula"
        :class="{ 'is-open': showFormulaPicker }"
        title="Sisipkan pecahan, simbol matematika, dan rumus IPA"
        @mousedown.prevent="saveSelection(); showFormulaPicker = !showFormulaPicker"
      >
        <Sigma :size="14" />
        <span v-if="!compact">Simbol &amp; Rumus</span>
      </button>
      <button
        type="button"
        class="q-tool-upload"
        :disabled="uploading"
        title="Unggah atau tempel gambar (Ctrl+V)"
        @mousedown.prevent="saveSelection()"
        @click="triggerImagePicker"
      >
        <ImagePlus :size="14" />
        <span v-if="!compact">{{ uploading ? 'Mengunggah...' : 'Upload Gambar' }}</span>
      </button>
      <input
        ref="fileInputRef"
        type="file"
        accept="image/png,image/jpeg,image/webp,image/gif"
        style="display:none"
        @change="handleFileSelect"
      />
    </div>

    <!-- PICKER SIMBOL MATEMATIKA, PECAHAN & RUMUS IPA -->
    <div v-if="showFormulaPicker" class="q-formula-popover">
      <div class="q-formula-top">
        <button type="button" class="q-frac-insert-btn" @mousedown.prevent="insertStackedFraction">
          + Sisipkan Pecahan Susun (a/b)
        </button>
        <span class="q-formula-hint">Gunakan tombol x² / x₂ di toolbar untuk pangkat &amp; rumus kimia</span>
      </div>
      <div v-for="grp in SYMBOL_GROUPS" :key="grp.label" class="q-symbol-group">
        <div class="q-symbol-label">{{ grp.label }}</div>
        <div class="q-symbol-row">
          <button
            v-for="sym in grp.items"
            :key="sym"
            type="button"
            class="q-symbol-btn"
            @mousedown.prevent="insertSymbol(sym)"
          >
            {{ sym }}
          </button>
        </div>
      </div>
    </div>

    <!-- PANEL PENGATURAN POSISI & UKURAN GAMBAR -->
    <div v-if="selectedImg" class="q-img-bar">
      <span class="q-img-bar-label">Posisi:</span>
      <button
        type="button"
        class="q-img-opt"
        :class="{ 'is-active': selectedAlign === 'q-img-left' }"
        title="Gambar di kiri, teks otomatis di sebelah kanan"
        @mousedown.prevent="setSelectedAlign('q-img-left')"
      >
        <AlignLeft :size="13" /> <span v-if="!compact">Kiri</span>
      </button>
      <button
        type="button"
        class="q-img-opt"
        :class="{ 'is-active': selectedAlign === 'q-img-right' }"
        title="Gambar di kanan, teks otomatis di sebelah kiri"
        @mousedown.prevent="setSelectedAlign('q-img-right')"
      >
        <AlignRight :size="13" /> <span v-if="!compact">Kanan</span>
      </button>
      <button
        type="button"
        class="q-img-opt"
        :class="{ 'is-active': selectedAlign === 'q-img-inline' }"
        title="Sejajar dalam satu baris teks"
        @mousedown.prevent="setSelectedAlign('q-img-inline')"
      >
        <Type :size="13" /> <span v-if="!compact">Sejajar</span>
      </button>
      <button
        type="button"
        class="q-img-opt"
        :class="{ 'is-active': selectedAlign === 'q-img-block' }"
        title="Gambar di tengah, teks di bawah"
        @mousedown.prevent="setSelectedAlign('q-img-block')"
      >
        <AlignCenter :size="13" /> <span v-if="!compact">Tengah</span>
      </button>

      <span class="q-tool-sep" />
      <button
        v-for="sz in ([
          { key: 'q-img-sm', label: 'S' },
          { key: 'q-img-md', label: 'M' },
          { key: 'q-img-lg', label: 'L' },
        ] as const)"
        :key="sz.key"
        type="button"
        class="q-img-opt"
        :class="{ 'is-active': selectedSize === sz.key }"
        @mousedown.prevent="setSelectedSize(sz.key)"
      >
        {{ sz.label }}
      </button>

      <button type="button" class="q-img-opt is-danger" title="Hapus gambar terpilih" @mousedown.prevent="removeSelectedImage">
        <Trash2 :size="13" />
      </button>
    </div>

    <div class="q-rich-input-wrap">
      <div
        ref="editorRef"
        class="q-rich-body q-rich-content"
        contenteditable="true"
        :data-placeholder="placeholder"
        :style="{ minHeight: `${minHeight}px` }"
        @click="handleEditorClick"
        @keyup="saveSelection"
        @mouseup="saveSelection"
        @focus="isFocused = true"
        @blur="handleBlur"
        @input="emitCurrentHtml"
        @paste="handlePaste"
      />
    </div>

    <p v-if="uploadError" class="q-rich-err">{{ uploadError }}</p>
  </div>
</template>

<style scoped>
.q-rich-shell {
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  overflow: hidden;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.q-rich-shell.is-focused {
  border-color: #475569;
  background: #ffffff;
  box-shadow: 0 0 0 2px rgba(71, 85, 105, 0.1);
}

.q-rich-shell.is-borderless {
  border: none;
  background: transparent;
  box-shadow: none;
  border-radius: 4px;
}

.q-rich-shell.is-borderless .q-rich-toolbar {
  border-radius: 4px;
  border: 1px solid #e2e8f0;
  margin-bottom: 4px;
}

.q-rich-toolbar {
  display: flex;
  align-items: center;
  gap: 3px;
  flex-wrap: wrap;
  padding: 5px 8px;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}

.q-rich-shell.is-compact .q-rich-toolbar {
  padding: 3px 6px;
  gap: 2px;
}

.q-toolbar-label-wrap {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-right: auto;
  padding-right: 4px;
  flex-shrink: 0;
}

.q-toolbar-label {
  font-size: 11.5px;
  font-weight: 700;
  color: #334155;
  letter-spacing: 0.02em;
  white-space: nowrap;
}

.q-rich-shell.is-compact .q-tool-btn,
.q-rich-shell.is-compact .q-tool-formula,
.q-rich-shell.is-compact .q-tool-upload {
  width: 23px;
  height: 23px;
  padding: 0;
  justify-content: center;
}

.q-rich-shell.is-compact .q-tool-sep {
  margin: 0 2px;
  height: 13px;
}

.q-rich-input-wrap {
  display: flex;
  align-items: center;
  gap: 6px;
}

.q-rich-input-wrap .q-rich-body {
  flex: 1;
  min-width: 0;
}

.q-tool-btn {
  width: 26px;
  height: 26px;
  border-radius: 4px;
  border: 1px solid transparent;
  background: transparent;
  color: #475569;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}

.q-tool-btn:hover {
  background: #ffffff;
  border-color: #cbd5e1;
  color: #0f172a;
}

.q-tool-sep {
  width: 1px;
  height: 15px;
  background: #cbd5e1;
  margin: 0 3px;
}

.q-tool-formula,
.q-tool-upload {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 26px;
  padding: 0 9px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.q-tool-formula:hover,
.q-tool-formula.is-open,
.q-tool-upload:hover:not(:disabled) {
  background: #f1f5f9;
  border-color: #94a3b8;
  color: #0f172a;
}

.q-tool-upload:disabled {
  opacity: 0.6;
  cursor: wait;
}

.q-formula-popover {
  padding: 10px 12px;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
  display: grid;
  gap: 8px;
}

.q-formula-top {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.q-frac-insert-btn {
  padding: 4px 10px;
  border-radius: 4px;
  border: 1px solid #94a3b8;
  background: #ffffff;
  color: #1e293b;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.q-frac-insert-btn:hover {
  background: #f1f5f9;
}

.q-formula-hint {
  font-size: 11px;
  color: #64748b;
}

.q-symbol-group {
  display: grid;
  gap: 4px;
}

.q-symbol-label {
  font-size: 10.5px;
  font-weight: 700;
  color: #64748b;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.q-symbol-row {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.q-symbol-btn {
  min-width: 28px;
  height: 26px;
  padding: 0 6px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #0f172a;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}

.q-symbol-btn:hover {
  border-color: #475569;
  background: #f1f5f9;
}

.q-img-bar {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
  padding: 5px 10px;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}

.q-img-bar-label {
  font-size: 11px;
  font-weight: 700;
  color: #475569;
}

.q-img-opt {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 7px;
  border-radius: 4px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 11.5px;
  font-weight: 600;
  cursor: pointer;
}

.q-img-opt.is-active {
  border-color: #1e293b;
  background: #1e293b;
  color: #ffffff;
}

.q-img-opt.is-danger {
  border-color: #e2e8f0;
  color: #b91c1c;
}

.q-img-opt.is-danger:hover {
  background: #fef2f2;
  border-color: #fca5a5;
}

.q-rich-body {
  padding: 9px 12px;
  font-size: 14px;
  font-weight: 500;
  line-height: 1.5;
  color: #0f172a;
  outline: none;
}

.q-rich-shell.is-compact .q-rich-body {
  padding: 6px 8px;
  font-size: 13.5px;
}

.q-rich-shell.is-borderless .q-rich-body {
  padding: 4px 6px;
}

.q-rich-body:empty::before {
  content: attr(data-placeholder);
  color: #94a3b8;
  font-weight: 400;
  pointer-events: none;
}

.q-rich-body :deep(img) {
  cursor: pointer;
}

.q-rich-body :deep(img.is-img-selected) {
  outline: 2px solid #334155;
  outline-offset: 2px;
}

.q-rich-err {
  margin: 0;
  padding: 6px 12px;
  background: #fff1f2;
  color: #be123c;
  font-size: 12px;
  font-weight: 600;
  border-top: 1px solid #fecdd3;
}
</style>
