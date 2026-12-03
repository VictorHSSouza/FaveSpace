import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { UNDO_DELAY, flushPending, useToast } from '@/composables/useToast';

describe('useToast', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => {
    const { toasts, dismiss } = useToast();
    [...toasts].forEach((toast) => dismiss(toast.id));
    vi.useRealTimers();
  });

  it('some sozinho depois do tempo do aviso', () => {
    const toast = useToast();
    toast.success('Salvo.');
    expect(toast.toasts).toHaveLength(1);
    vi.advanceTimersByTime(4000);
    expect(toast.toasts).toHaveLength(0);
  });

  it('não some enquanto está pausado (mouse ou foco no aviso)', () => {
    const toast = useToast();
    const id = toast.success('Salvo.');
    vi.advanceTimersByTime(3000);
    toast.pause(id);
    vi.advanceTimersByTime(60000);
    expect(toast.toasts).toHaveLength(1);
    toast.resume(id);
    vi.advanceTimersByTime(999);
    expect(toast.toasts).toHaveLength(1);
    vi.advanceTimersByTime(1);
    expect(toast.toasts).toHaveLength(0);
  });

  it('só envia a ação adiada quando o tempo acaba', async () => {
    const toast = useToast();
    const commit = vi.fn().mockResolvedValue(undefined);
    toast.undoable({ message: 'Removido.', commit, undo: vi.fn() });
    await vi.advanceTimersByTimeAsync(UNDO_DELAY - 1);
    expect(commit).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(1);
    expect(commit).toHaveBeenCalledWith(false);
    expect(toast.toasts).toHaveLength(0);
  });

  it('desfazer cancela o envio', async () => {
    const toast = useToast();
    const commit = vi.fn();
    const undo = vi.fn();
    toast.undoable({ message: 'Removido.', commit, undo });
    toast.toasts[0].action!.run();
    await vi.advanceTimersByTimeAsync(UNDO_DELAY * 2);
    expect(undo).toHaveBeenCalledOnce();
    expect(commit).not.toHaveBeenCalled();
  });

  it('fechar o aviso no "x" confirma a ação na hora', async () => {
    const toast = useToast();
    const commit = vi.fn().mockResolvedValue(undefined);
    toast.undoable({ message: 'Removido.', commit, undo: vi.fn() });
    toast.dismiss(toast.toasts[0].id);
    expect(commit).toHaveBeenCalledOnce();
    await vi.advanceTimersByTimeAsync(UNDO_DELAY);
    expect(commit).toHaveBeenCalledOnce();
  });

  it('envia na hora (com keepalive) o que está pendente ao sair', async () => {
    const toast = useToast();
    const commit = vi.fn().mockResolvedValue(undefined);
    toast.undoable({ message: 'Removido.', commit, undo: vi.fn() });
    await flushPending();
    expect(commit).toHaveBeenCalledWith(true);
    expect(toast.toasts).toHaveLength(0);
    await vi.advanceTimersByTimeAsync(UNDO_DELAY);
    expect(commit).toHaveBeenCalledOnce();
  });

  it('avisa quando o envio falha', async () => {
    const toast = useToast();
    const onError = vi.fn();
    toast.undoable({
      message: 'Removido.',
      commit: () => Promise.reject(new Error('falhou')),
      undo: vi.fn(),
      onError,
    });
    await vi.advanceTimersByTimeAsync(UNDO_DELAY);
    expect(onError).toHaveBeenCalledOnce();
  });
});
