import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/form';
import { u } from '@/lib/utils';
import type { SharedProps } from '@/types';

export default function Login() {
    const { school } = usePage<SharedProps>().props;
    const form = useForm({ login: '', password: '', remember: true });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(u('login'), { onFinish: () => form.reset('password') });
    }

    return (
        <div className="flex min-h-full items-center justify-center bg-slate-50 px-4 py-12">
            <Head title="Sign in" />
            <div className="w-full max-w-sm">
                <div className="mb-6 text-center">
                    {school?.logo_url ? (
                        <img src={school.logo_url} alt="" className="mx-auto size-14 object-contain" />
                    ) : (
                        <div className="mx-auto flex size-12 items-center justify-center rounded-lg bg-slate-900 text-lg font-bold text-white">
                            {(school?.name ?? 'S').slice(0, 1)}
                        </div>
                    )}
                    <h1 className="mt-3 text-lg font-semibold text-slate-900">{school?.name}</h1>
                    {school?.name_ur && (
                        <p lang="ur" className="text-base text-slate-600">
                            {school.name_ur}
                        </p>
                    )}
                    {school?.campus_name && <p className="text-[13px] text-slate-500">{school.campus_name}</p>}
                </div>

                <form onSubmit={submit} className="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <Field label="Email or mobile number" htmlFor="login" error={form.errors.login}>
                        <Input
                            id="login"
                            autoFocus
                            autoComplete="username"
                            value={form.data.login}
                            onChange={(e) => form.setData('login', e.target.value)}
                            aria-invalid={!!form.errors.login}
                        />
                    </Field>
                    <Field label="Password" htmlFor="password" error={form.errors.password}>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="current-password"
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                    </Field>
                    <label className="flex items-center gap-2 text-[13px] text-slate-600">
                        <input type="checkbox" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} />
                        Keep me signed in on this computer
                    </label>
                    <Button type="submit" className="w-full" loading={form.processing}>
                        Sign in
                    </Button>
                </form>
            </div>
        </div>
    );
}

/** Full-screen page: no app shell. */
Login.layout = (page: ReactNode) => page;
