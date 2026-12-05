#!/usr/bin/env python3
"""Package MyScent for the InfinityFree htdocs document root."""

import argparse
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile


project = Path(__file__).resolve().parents[1]
modules = (
    "actions.php", "admin-actions.php", "admin-view.php", "avatar.php",
    "bootstrap.php", "browse.php", "cabinet-media.php", "cart-functions.php",
    "catalog-attributes.php", "catalog-editor.php", "delivery.php",
    "favorite-button.php", "filters.php", "form-feedback.php",
    "header-avatar.php", "header-cart.php", "information.php",
    "member-view.php", "order-period.php", "orders-view.php",
    "product-account.php", "session.php", "supply-actions.php", "supply-view.php",
)


def build(archive, hostname):
    with ZipFile(archive, "w", compression=ZIP_DEFLATED) as release:
        release.writestr(
            ".htaccess",
            "DirectoryIndex index.php\n"
            "RewriteEngine On\n"
            "RewriteRule ^_myscent(?:/|$) - [F,L]\n"
            "RewriteCond %{HTTPS} off\n"
            f"RewriteRule ^ https://{hostname}%{{REQUEST_URI}} [R=301,L]\n",
        )
        release.writestr("_myscent/.htaccess", "Require all denied\n")
        for module in modules:
            release.write(project / module, f"_myscent/{module}")

        public = project / "public"
        for source in sorted(public.rglob("*")):
            path = source.relative_to(public)
            if not source.is_file() or source.is_symlink() or any(
                part.startswith(".") for part in path.parts
            ):
                continue
            if source.suffix == ".php":
                content = source.read_text(encoding="utf-8")
                content = content.replace("dirname(__DIR__)", "(__DIR__.'/_myscent')")
                release.writestr(path.as_posix(), content)
            else:
                release.write(source, path.as_posix())


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="path to a new release ZIP")
    parser.add_argument("--hostname", default="lunatag.ct.ws")
    args = parser.parse_args()
    if not all(
        label and label.isascii() and label.replace("-", "a").isalnum()
        for label in args.hostname.split(".")
    ):
        parser.error("--hostname must be a DNS name")
    args.archive.parent.mkdir(parents=True, exist_ok=True)
    build(args.archive, args.hostname)
