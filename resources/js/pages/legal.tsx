import { Head, Link } from '@inertiajs/react';

export default function Legal({ title, html }: { title: string; html: string }) {
    return (
        <>
            <Head title={title} />
            <main className="mx-auto max-w-3xl px-4 py-10">
                <Link href="/" className="text-sm underline">
                    Back to home
                </Link>
                <h1 className="mt-4 text-3xl font-semibold">{title}</h1>
                {/* Server-rendered from superadmin Markdown with raw HTML stripped. */}
                <div
                    className="mt-6 text-sm leading-7 [&_a]:underline [&_h2]:mt-8 [&_h2]:text-lg [&_h2]:font-semibold [&_li]:ml-5 [&_li]:list-disc [&_p]:mt-3 [&_ul]:mt-3"
                    dangerouslySetInnerHTML={{ __html: html }}
                />
            </main>
        </>
    );
}
