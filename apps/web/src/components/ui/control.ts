export type ButtonVariant = 'default' | 'primary' | 'ghost' | 'danger';
export type ControlSize = 'sm' | 'md';

export const buttonBase =
  'inline-flex items-center justify-center gap-2 rounded-lg border font-semibold text-center transition-colors disabled:cursor-default disabled:opacity-55';
export const buttonVariants: Record<ButtonVariant, string> = {
  default: 'border-line bg-paper text-ink hover:bg-subtle',
  primary: 'border-action bg-action text-on-action hover:brightness-95',
  ghost: 'border-transparent bg-transparent text-accent hover:bg-selected',
  danger: 'border-line bg-paper text-danger hover:bg-subtle',
};
export const buttonSizes: Record<ControlSize, string> = {
  sm: 'px-3 py-1.5 text-xs',
  md: 'px-4 py-2 text-sm',
};
export const fieldControl =
  'w-full min-w-0 rounded-md border border-line bg-paper px-3 py-2.5 text-sm text-ink placeholder:text-muted disabled:cursor-default disabled:opacity-55 aria-invalid:border-danger';
