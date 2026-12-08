// CodeMirror 6 bundle for the CMS admin (built with esbuild into public/assets/vendor/codemirror/codemirror.js).
import { EditorView, basicSetup } from 'codemirror';
import { keymap } from '@codemirror/view';
import { EditorState, Compartment } from '@codemirror/state';
import { indentWithTab } from '@codemirror/commands';
import { html } from '@codemirror/lang-html';
import { css } from '@codemirror/lang-css';
import { javascript } from '@codemirror/lang-javascript';
window.CM = { EditorView, EditorState, Compartment, basicSetup, keymap, indentWithTab, html, css, javascript };
