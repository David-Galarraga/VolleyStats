import { InertiaLinkProps, Link } from '@inertiajs/react';

export default function NavLink({
    active = false,
    className = '',
    children,
    ...props
}: InertiaLinkProps & { active: boolean }) {
    return (
        <Link
            {...props}
            className={
                'inline-flex items-center whitespace-nowrap border-b-2 px-3 py-3 text-base font-medium transition duration-150 ease-in-out focus:outline-none sm:py-4 ' +
                (active
                    ? 'border-yellow-400 text-primary focus:border-yellow-400 focus:text-primary'
                    : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700 focus:border-slate-300 focus:text-slate-700') +
                ' ' +
                className
            }
        >
            {children}
        </Link>
    );
}
