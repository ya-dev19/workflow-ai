import { Icon } from './Icon';

interface HeaderProps {
  activePage: 'overview' | 'tasks' | 'reports';
}

export function Header({ activePage }: HeaderProps) {
  const pageTitle = activePage === 'tasks' ? 'タスク管理' : activePage === 'reports' ? '作業報告' : '概要';

  return (
    <header className="topbar">
      <div className="mobile-brand"><span className="brand-mark"><Icon name="overview" size={18} /></span> workflow<small>AI</small></div>
      <div className="breadcrumbs"><span>ワークスペース</span><span className="breadcrumb-divider">/</span><strong>{pageTitle}</strong></div>
      <div className="topbar-actions">
        <span className="header-date"><span className="live-dot" /> 2026年12月16日（火）</span>
        <details className="mobile-nav-menu">
          <summary>画面移動</summary>
          <nav aria-label="画面移動">
            <a href="#overview" onClick={(event) => event.currentTarget.closest('details')?.removeAttribute('open')}>概要</a>
            <a href="#tasks" onClick={(event) => event.currentTarget.closest('details')?.removeAttribute('open')}>タスク</a>
            <a href="#reports" onClick={(event) => event.currentTarget.closest('details')?.removeAttribute('open')}>作業報告</a>
          </nav>
        </details>
        <button className="icon-button search-button" type="button" aria-label="検索"><Icon name="search" /></button>
        <button className="icon-button notification-button" type="button" aria-label="通知"><Icon name="bell" /><i /></button>
        <span className="avatar avatar-blue header-avatar">山花</span>
      </div>
    </header>
  );
}
