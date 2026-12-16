import React from 'react';
import { createRoot } from 'react-dom/client';

function App() {
  const [status, setStatus] = React.useState('Laravel APIに接続中…');

  React.useEffect(() => {
    fetch('/api/health')
      .then(async (response) => {
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        setStatus('接続成功（HTTP 200）');
      })
      .catch((error: unknown) => {
        setStatus(`API接続に失敗しました: ${String(error)}`);
      });
  }, []);

  return (
    <main style={{ fontFamily: 'sans-serif', margin: '3rem auto', maxWidth: 720 }}>
      <h1>WorkFlow AI 開発環境</h1>
      <p>React + TypeScript frontend</p>
      <p>Laravel API: {status}</p>
    </main>
  );
}

createRoot(document.getElementById('root')!).render(<App />);
