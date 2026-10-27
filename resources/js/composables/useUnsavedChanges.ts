import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

export function useUnsavedChanges(form: { isDirty: boolean; processing: boolean }): void {
    const beforeUnload = (event: BeforeUnloadEvent): void => {
        if (form.isDirty && !form.processing) {
            event.preventDefault();
            event.returnValue = '';
        }
    };
    const removeListener = router.on('before', (event) => {
        if (event.detail.visit.method === 'get' && form.isDirty && !form.processing) {
            return window.confirm('You have unsaved changes. Leave without saving?');
        }
    });
    onMounted(() => window.addEventListener('beforeunload', beforeUnload));
    onBeforeUnmount(() => {
        removeListener();
        window.removeEventListener('beforeunload', beforeUnload);
    });
}
