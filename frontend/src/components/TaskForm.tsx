import { useState, type FormEvent } from 'react';
import type { Task, TaskInput, TaskPriority, TaskStatus } from '../types/task';

interface TaskFormProps {
  task: Task | null;
  submitting: boolean;
  error: string | null;
  onCancel: () => void;
  onSubmit: (input: TaskInput) => void;
}

export function TaskForm({ task, submitting, error, onCancel, onSubmit }: TaskFormProps) {
  const [title, setTitle] = useState(task?.title ?? '');
  const [description, setDescription] = useState(task?.description ?? '');
  const [status, setStatus] = useState<TaskStatus>(task?.status ?? 'pending');
  const [priority, setPriority] = useState<TaskPriority>(task?.priority ?? 'medium');
  const [dueDate, setDueDate] = useState(task?.due_date ?? '');

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSubmit({
      title: title.trim(),
      description: description.trim() || null,
      status,
      priority,
      due_date: dueDate || null,
    });
  }

  return (
    <form className="task-form" onSubmit={handleSubmit}>
      {error && <p className="task-form-error" role="alert">{error}</p>}
      <label className="task-field task-field-wide">
        <span>タスク名 <i>必須</i></span>
        <input autoFocus required maxLength={255} value={title} onChange={(event) => setTitle(event.target.value)} placeholder="例：月次レポートを作成" />
      </label>
      <label className="task-field task-field-wide">
        <span>説明</span>
        <textarea rows={3} value={description} onChange={(event) => setDescription(event.target.value)} placeholder="タスクの内容や補足を入力" />
      </label>
      <label className="task-field">
        <span>ステータス</span>
        <select value={status} onChange={(event) => setStatus(event.target.value as TaskStatus)}>
          <option value="pending">未着手</option>
          <option value="in_progress">進行中</option>
          <option value="completed">完了</option>
        </select>
      </label>
      <label className="task-field">
        <span>優先度</span>
        <select value={priority} onChange={(event) => setPriority(event.target.value as TaskPriority)}>
          <option value="low">低</option>
          <option value="medium">中</option>
          <option value="high">高</option>
        </select>
      </label>
      <label className="task-field">
        <span>期限</span>
        <input type="date" value={dueDate} onChange={(event) => setDueDate(event.target.value)} />
      </label>
      <div className="task-form-actions">
        <button className="secondary-button" type="button" onClick={onCancel} disabled={submitting}>キャンセル</button>
        <button className="primary-button" type="submit" disabled={submitting}>{submitting ? '保存中…' : task ? '変更を保存' : 'タスクを登録'}</button>
      </div>
    </form>
  );
}
