import type { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 32 34"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path
                fillRule="evenodd"
                d="M7 5h10a8 8 0 0 1 2 15.75L26 29h-7l-6-8v8H7V5zm6 5v6h4a3 3 0 0 0 0-6h-4z"
            />
        </svg>
    );
}
