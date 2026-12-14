// Fallback for hosting without the normal HTML-to-PHP rewrite.
const page=location.pathname.endsWith('account.html')?'account.php':'index.php';
location.replace(page+location.search+location.hash);
