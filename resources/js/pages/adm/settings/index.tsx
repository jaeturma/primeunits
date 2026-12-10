import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Values = Record<string, Record<string, string>>;

type Result = { group: string; ok: boolean; message: string };

type FieldSpec = {
    name: string;
    label: string;
    type?: 'text' | 'password' | 'number' | 'checkbox' | 'textarea' | 'select';
    options?: Array<[string, string]>;
};

export default function Settings({
    values,
    savedSecrets,
    redirectUris,
}: {
    values: Values;
    savedSecrets: string[];
    redirectUris: { google: string; facebook: string };
}) {
    const social = (provider: 'google' | 'facebook'): FieldSpec[] => [
        { name: 'enabled', label: 'Show the sign-in button', type: 'checkbox' },
        {
            name: 'client_id',
            label: provider === 'google' ? 'Client ID' : 'App ID',
        },
        {
            name: 'client_secret',
            label: provider === 'google' ? 'Client secret' : 'App secret',
            type: 'password',
        },
    ];

    return (
        <>
            <Head title="Site Settings" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">Site Settings</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Save a section before testing it: tests use the saved
                        values.
                    </p>
                </div>

                <Section
                    group="smtp"
                    title="Email (SMTP)"
                    testLabel="Send test email to me"
                    values={values.smtp}
                    savedSecrets={savedSecrets}
                    fields={[
                        { name: 'host', label: 'Host' },
                        { name: 'port', label: 'Port', type: 'number' },
                        { name: 'username', label: 'Username' },
                        {
                            name: 'password',
                            label: 'Password',
                            type: 'password',
                        },
                        {
                            name: 'scheme',
                            label: 'Encryption',
                            type: 'select',
                            options: [
                                ['smtp', 'STARTTLS (usually port 587)'],
                                ['smtps', 'SSL/TLS (usually port 465)'],
                            ],
                        },
                        { name: 'from_address', label: 'From address' },
                        { name: 'from_name', label: 'From name' },
                    ]}
                />
                <Section
                    group="recaptcha"
                    title="reCAPTCHA (v2 checkbox)"
                    testLabel="Test secret key"
                    help="Protects registration and new listings."
                    values={values.recaptcha}
                    savedSecrets={savedSecrets}
                    fields={[
                        {
                            name: 'enabled',
                            label: 'Require reCAPTCHA',
                            type: 'checkbox',
                        },
                        { name: 'site_key', label: 'Site key' },
                        {
                            name: 'secret_key',
                            label: 'Secret key',
                            type: 'password',
                        },
                    ]}
                />
                <Section
                    group="google"
                    title="Google (Gmail) sign-in"
                    testLabel="Test connection"
                    help={`Authorized redirect URI: ${redirectUris.google}`}
                    values={values.google}
                    savedSecrets={savedSecrets}
                    fields={social('google')}
                />
                <Section
                    group="facebook"
                    title="Facebook sign-in"
                    testLabel="Test connection"
                    help={`Valid OAuth redirect URI: ${redirectUris.facebook}`}
                    values={values.facebook}
                    savedSecrets={savedSecrets}
                    fields={social('facebook')}
                />
                <Section
                    group="legal"
                    title="Terms of Service and Privacy Policy"
                    help="Markdown. Public pages: /terms and /privacy."
                    values={values.legal}
                    savedSecrets={savedSecrets}
                    fields={[
                        {
                            name: 'terms',
                            label: 'Terms of Service',
                            type: 'textarea',
                        },
                        {
                            name: 'privacy',
                            label: 'Privacy Policy',
                            type: 'textarea',
                        },
                    ]}
                />
            </div>
        </>
    );
}

function Section({
    group,
    title,
    help,
    testLabel,
    fields,
    values,
    savedSecrets,
}: {
    group: string;
    title: string;
    help?: string;
    testLabel?: string;
    fields: FieldSpec[];
    values: Record<string, string>;
    savedSecrets: string[];
}) {
    const result = (usePage().props.flash as { settingsResult?: Result })
        .settingsResult;
    const { data, setData, post, transform, processing, errors } = useForm<
        Record<string, string>
    >(values);
    const inputClass = 'rounded-md border bg-background px-3 py-2 text-sm';

    transform((current) =>
        Object.fromEntries(
            fields.map(({ name, type }) => [
                name,
                type === 'checkbox' ? current[name] === '1' : current[name],
            ]),
        ),
    );

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post(`/adm/settings/${group}`, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="rounded-lg border p-5">
            <h2 className="font-medium">{title}</h2>
            {help && (
                <p className="mt-1 text-xs break-all text-muted-foreground">
                    {help}
                </p>
            )}

            <div className="mt-4 grid gap-4">
                {fields.map((field) => (
                    <label
                        key={field.name}
                        className={
                            field.type === 'checkbox'
                                ? 'flex items-center gap-2 text-sm'
                                : 'grid gap-1 text-sm'
                        }
                    >
                        {field.type === 'checkbox' ? (
                            <input
                                type="checkbox"
                                checked={data[field.name] === '1'}
                                onChange={(event) =>
                                    setData(
                                        field.name,
                                        event.target.checked ? '1' : '0',
                                    )
                                }
                            />
                        ) : null}
                        <span className="font-medium">{field.label}</span>
                        {field.type === 'textarea' && (
                            <textarea
                                rows={12}
                                value={data[field.name]}
                                onChange={(event) =>
                                    setData(field.name, event.target.value)
                                }
                                className={`${inputClass} font-mono`}
                            />
                        )}
                        {field.type === 'select' && (
                            <select
                                value={data[field.name] || 'smtp'}
                                onChange={(event) =>
                                    setData(field.name, event.target.value)
                                }
                                className={inputClass}
                            >
                                {field.options?.map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        )}
                        {!['checkbox', 'textarea', 'select'].includes(
                            field.type ?? 'text',
                        ) && (
                            <input
                                type={field.type ?? 'text'}
                                value={data[field.name]}
                                autoComplete="new-password"
                                placeholder={
                                    savedSecrets.includes(
                                        `${group}.${field.name}`,
                                    )
                                        ? 'Saved. Leave blank to keep it.'
                                        : ''
                                }
                                onChange={(event) =>
                                    setData(field.name, event.target.value)
                                }
                                className={inputClass}
                            />
                        )}
                        {errors[field.name] && (
                            <span className="text-xs text-destructive">
                                {errors[field.name]}
                            </span>
                        )}
                    </label>
                ))}
            </div>

            <div className="mt-4 flex flex-wrap items-center gap-3">
                <button
                    type="submit"
                    disabled={processing}
                    className="h-9 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground disabled:opacity-50"
                >
                    Save
                </button>
                {testLabel && (
                    <button
                        type="button"
                        onClick={() =>
                            router.post(
                                `/adm/settings/${group}/test`,
                                {},
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                        className="h-9 rounded-md border px-4 text-sm hover:bg-accent"
                    >
                        {testLabel}
                    </button>
                )}
                {result?.group === group && (
                    <p
                        role="status"
                        className={`text-sm ${result.ok ? 'text-green-600' : 'text-destructive'}`}
                    >
                        {result.message}
                    </p>
                )}
            </div>
        </form>
    );
}
