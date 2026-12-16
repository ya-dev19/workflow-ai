import { Icon } from './Icon';

interface StatCardProps {
  label: string;
  value: number | string;
  note: string;
  trend?: string;
  icon: 'tasks' | 'clock' | 'check' | 'alert';
  tone: 'blue' | 'violet' | 'green' | 'orange';
}

export function StatCard({ label, value, note, trend, icon, tone }: StatCardProps) {
  return (
    <article className="stat-card">
      <div className="stat-topline"><span className={`stat-icon ${tone}`}><Icon name={icon} size={19} /></span>{trend && <span className="stat-trend"><Icon name="trend" size={14} /> {trend}</span>}</div>
      <p className="stat-label">{label}</p>
      <div className="stat-value-row"><strong>{value}</strong><span>{note}</span></div>
    </article>
  );
}
