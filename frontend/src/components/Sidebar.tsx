import { Icon } from './Icon';

const navigation = [
  { label: '概要', href: '#overview', icon: 'overview' as const },
  { label: 'タスク', href: '#tasks', icon: 'tasks' as const },
  { label: '作業報告', href: '#reports', icon: 'reports' as const },
  { label: 'AI分析', href: '#ai-insights', icon: 'insights' as const, badge: '2' },
  { label: '履歴', href: '#history', icon: 'history' as const },
];

interface SidebarProps {
  activePage: 'overview' | 'tasks' | 'reports';
}

export function Sidebar({ activePage }: SidebarProps) {
  return (
    <aside className="sidebar">
      <a className="brand" href="#overview" aria-label="WorkFlow AI ホーム">
        <span className="brand-mark"><Icon name="overview" size={19} /></span>
        <span className="brand-name">work<span>flow</span><small>AI</small></span>
      </a>
      <span className="nav-label">ワークスペース</span>
      <nav className="navigation" aria-label="メインナビゲーション">
        {navigation.map((item) => (
          <a className={`nav-item${(item.label === 'タスク' ? activePage === 'tasks' : item.label === '作業報告' ? activePage === 'reports' : item.label === '概要' && activePage === 'overview') ? ' active' : ''}`} href={item.href} key={item.label} aria-current={(item.label === 'タスク' ? activePage === 'tasks' : item.label === '作業報告' ? activePage === 'reports' : item.label === '概要' && activePage === 'overview') ? 'page' : undefined}>
            <Icon name={item.icon} size={19} />
            <span>{item.label}</span>
            {item.badge && <span className="nav-badge">{item.badge}</span>}
          </a>
        ))}
      </nav>
      <div className="sidebar-bottom">
        <div className="help-card">
          <span className="help-icon"><Icon name="sparkle" size={17} /></span>
          <strong>仕事を、もっとスムーズに。</strong>
          <p>AI分析で、日々の業務から新しい気づきを見つけましょう。</p>
          <a href="#ai-insights">AI分析を見る <span>→</span></a>
        </div>
        <button className="profile-row" type="button">
          <span className="avatar avatar-navy">山花</span>
          <span className="profile-copy"><strong>山田 花子</strong><small>管理者</small></span>
          <Icon name="more" size={18} />
        </button>
      </div>
    </aside>
  );
}
