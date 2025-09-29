import { toast as sonnerToast, type ToastOptions } from 'sonner';

export function useToast() {
  const toast = {
    success: (message: string, options?: ToastOptions) => {
      sonnerToast.success(message, options);
    },
    error: (message: string, options?: ToastOptions) => {
      sonnerToast.error(message, options);
    },
    info: (message: string, options?: ToastOptions) => {
      sonnerToast(message, options);
    },
  };

  return toast;
}
