export type ButtonVariant = 'default' | 'primary' | 'ghost' | 'danger';
export type ControlSize = 'sm' | 'md';

export const buttonBase = 'ui-button';
export const buttonVariants: Record<ButtonVariant, string> = {
  default: 'ui-button-default',
  primary: 'ui-button-primary',
  ghost: 'ui-button-ghost',
  danger: 'ui-button-danger',
};
export const buttonSizes: Record<ControlSize, string> = {
  sm: 'ui-button-sm',
  md: 'ui-button-md',
};
export const fieldControl = 'ui-field-control';
