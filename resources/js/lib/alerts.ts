import Swal from 'sweetalert2';

/** One missing / wrong field: the input's DOM id (to focus it) and the message to show. */
export interface FormProblem {
    id: string;
    message: string;
}

const BRAND = '#187f65';

const escapeHtml = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);

/** Bring the first problem field into view and focus it (after the alert closes). */
function focusField(id?: string) {
    if (!id) return;
    const el = document.getElementById(id);
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.focus({ preventScroll: true });
}

/** SweetAlert listing what still needs filling in, e.g. "Describe the problem." */
export async function showFormProblems(problems: FormProblem[], title = 'Please complete the form'): Promise<void> {
    if (!problems.length) return;
    await Swal.fire({
        icon: 'warning',
        title,
        html:
            '<ul style="text-align:left;margin:0 auto;max-width:22rem;padding-left:1.2rem;list-style:disc;line-height:1.7">' +
            problems.map((p) => `<li>${escapeHtml(p.message)}</li>`).join('') +
            '</ul>',
        confirmButtonText: 'OK',
        confirmButtonColor: BRAND,
        returnFocus: false,
    });
    focusField(problems[0].id);
}

/** Server-side validation errors (Inertia onError) shown the same way. Keys are field names = input ids. */
export function showServerErrors(errors: Record<string, string>): Promise<void> {
    return showFormProblems(
        Object.entries(errors).map(([field, message]) => ({ id: field.split('.')[0], message })),
        'Please check the form',
    );
}
