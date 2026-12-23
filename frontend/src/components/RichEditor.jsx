import { useEffect, useRef } from 'react';

const TOOLS = [
  ['bold', 'B', 'Tebal'], ['italic', 'I', 'Miring'], ['underline', 'U', 'Garis bawah'],
  ['formatBlock:h2', 'H', 'Judul'], ['formatBlock:p', 'P', 'Paragraf'],
  ['insertUnorderedList', '• Daftar', 'Daftar poin'], ['insertOrderedList', '1. Daftar', 'Daftar nomor'],
];

/** Editor teks berformat sederhana. `initial` hanya dibaca saat dipasang; server membersihkan hasilnya. */
export function RichEditor({ initial, onChange }) {
  const ref = useRef(null);
  const first = useRef(initial);
  useEffect(() => { ref.current.innerHTML = first.current; }, []);

  const emit = () => onChange(ref.current.innerHTML);
  const run = (tool) => {
    const [command, value] = tool.split(':');
    ref.current.focus();
    document.execCommand(command, false, value);
    emit();
  };
  const paste = (e) => {
    e.preventDefault();
    document.execCommand('insertText', false, e.clipboardData.getData('text/plain'));
  };

  return (
    <div>
      <div className="toolbar">
        {TOOLS.map(([tool, label, title]) => (
          <button key={tool} type="button" className="icon-btn rich-tool" title={title} aria-label={title}
            onMouseDown={(e) => e.preventDefault()} onClick={() => run(tool)}>{label}</button>
        ))}
      </div>
      <div ref={ref} className="input rich-area" contentEditable role="textbox" aria-multiline="true" aria-label="Jawaban"
        onInput={emit} onPaste={paste} />
    </div>
  );
}
