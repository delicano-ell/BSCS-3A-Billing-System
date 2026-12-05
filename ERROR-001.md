Error ID: #001
Date and Time: 2026-12-03 14:13 +08:00
Affected Module: Authentication / Login
Error Description: Black screen on login page
Root Cause: The Laravel Inertia adapter was v3.8.0 while @inertiajs/react and @inertiajs/core were v2.0.3. The server rendered the initial page as a JSON script adjacent to an empty #app element, but the v2 client attempted to parse #app.dataset.page. This produced `SyntaxError: "undefined" is not valid JSON` and prevented React from rendering.
Affected Files: package.json, package-lock.json; resources/views/app.blade.php was the root template and was inspected but its Inertia markup was not changed.
Solution Implemented: Updated @inertiajs/react to ^3.11.0, aligning the React and core adapters to v3.11.0 while retaining the existing Laravel Inertia markup, login design, and favicon.
Verification: `npm run build` passed; `php artisan test --filter=AuthenticationTest` passed (4 tests, 8 assertions); browser verification of /login showed the complete login form with no JavaScript errors or failed requests; linked JavaScript/CSS assets and /favicon.svg returned HTTP 200; favicon SVG parsed as valid XML.
Status: Resolved
