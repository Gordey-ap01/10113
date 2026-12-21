"""Gordey_ap01 · Сервис 101. Initial WordPress migration checks, before editorial changes."""
import json
import os
import threading
import xml.etree.ElementTree as ET
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

import requests
from bs4 import BeautifulSoup


HOST = os.environ["WP_STAGE_ORIGIN"].rstrip("/")
if not HOST.startswith("https://wp-stage.") or urlsplit(HOST).path or urlsplit(HOST).username:
    raise ValueError("WP_STAGE_ORIGIN must be the HTTPS origin of a wp-stage host")
HOME = HOST + "/spravochnik/"
SOURCE = Path(__file__).resolve().parents[1] / "wp-content/mu-plugins/s101-guide"
ARTICLES = json.loads((SOURCE / "topics.json").read_text(encoding="utf-8"))
GROUPS = {item["g"] for item in ARTICLES.values()}
SESSION = threading.local()


def fetch(url):
    assert url.startswith(HOST + "/"), url
    if not hasattr(SESSION, "client"):
        SESSION.client = requests.Session()
        SESSION.client.mount("https://", requests.adapters.HTTPAdapter(max_retries=2))
    response = SESSION.client.get(url, timeout=30, allow_redirects=False)
    assert response.status_code == 200, (url, response.status_code)
    if url.startswith(HOME):
        assert response.headers.get("X-Service101-Guide") == "wordpress", (url, "seed fallback")
    if not url.startswith(HOST + "/wp-content/mu-plugins/s101-guide/"):
        assert "noindex" in response.headers.get("X-Robots-Tag", "").lower(), url
    return response.content.decode("utf-8-sig")


def check_page(url):
    page = BeautifulSoup(fetch(url), "html.parser")
    slug = url[len(HOME):].strip("/")
    article = ARTICLES.get(slug)
    if url == HOME:
        for name in ("guide.css", "nav.css", "guide.js", "editor.css", "editor.js"):
            local = (SOURCE / name).read_text(encoding="utf-8")
            path = HOST + "/wp-content/mu-plugins/s101-guide/" + name
            assert fetch(path).replace("\r\n", "\n") == local, path
    assert not page.select('link[href*="/s101-guide/editor.css"],script[src*="/s101-guide/editor.js"]'), url
    assert len(page.select("h1")) == 1, url
    assert len(page.select("title")) == len(page.select("meta[name=description]")) == 1, url
    assert [a["href"] for a in page.select('link[rel=canonical]')] == [url], url
    graph = json.loads(page.select_one('script[type="application/ld+json"]').string)["@graph"]
    types = [e["@type"] for e in graph]
    assert "BreadcrumbList" in types and types.count("LocalBusiness") == 2, url
    assert ("Article" if article else "CollectionPage") in types, url
    assert any(e.get("url") == url for e in graph), url
    quick_links = page.select(".g101-local a[href*='s101_action']")
    assert len(quick_links) == 3, url
    assert {parse_qs(urlsplit(a["href"]).query)["s101_action"][0] for a in quick_links} == {"book","visit","ask"}, url
    for link in quick_links:
        assert parse_qs(urlsplit(link["href"]).query)["s101_guide"] == [slug or "index"], url
    if article:
        assert page.h1.get_text(strip=True) == article["title"], url
        assert page.select_one(".g101-lede").get_text() == article["intro"], url
        assert [p.get_text() for p in page.select(".g101-step p")] == article["body"], url
        order = [el["class"][0] for el in page.select("article > .g101-step, article > .g101-photo")]
        expected = ["g101-photo", "g101-step", "g101-step", "g101-photo", "g101-step"]
        if slug in {"water", "swelling"}:
            expected[0], expected[1] = expected[1], expected[0]
        assert order == expected, url
        frames = page.select("article .g101-photo")
        spec = article["illustrations"]
        assert len(frames) == len(spec["labels"]) == 2, url
        for col, frame in enumerate(frames):
            label = spec["labels"][col]
            assert label in frame.figcaption.get_text() and frame.img.get("alt"), url
            assert frame.select_one(f".g101-r{spec['row']}.g101-c{col}"), url
            assert frame.img["src"] == HOST + f"/wp-content/mu-plugins/s101-guide/pictures/scene-{spec['sheet']:02}.webp", url
        actions = set()
        for link in page.select("#g101-help a[href*='s101_action']"):
            target = urlsplit(link["href"])
            query = parse_qs(target.query)
            assert target.netloc == urlsplit(HOST).netloc and target.scheme == "https", url
            assert query["s101_guide"] == [slug], url
            action = query["s101_action"][0]
            actions.add(action)
            if action in ("service", "book") and "path" in article:
                assert target.path == article["path"] and target.fragment == "s101-" + article["code"], url
            else:
                assert target.path == "/" and target.fragment == ("onsite-service" if action == "visit" else "contacts"), url
        assert actions == ({"ask", "visit", "book"} | ({"service"} if "path" in article else set())), url
    else:
        expected = {HOME + k + "/" for k, v in ARTICLES.items() if not slug or v["g"] == slug}
        assert {a["href"] for a in page.select("#topics .g101-card")} == expected, url
    return page.title.get_text(strip=True), page.select_one("meta[name=description]")["content"]


def check_picture(file):
    url = HOST + "/wp-content/mu-plugins/s101-guide/pictures/" + file.name
    response = requests.get(url, timeout=30, allow_redirects=False)
    assert response.status_code == 200 and response.headers["Content-Type"].startswith("image/webp"), url
    assert response.content == file.read_bytes(), url


def check_catalog(path):
    page = BeautifulSoup(fetch(HOST + path), "html.parser")
    assert page.select_one('.g101-foot a')["href"] == HOME
    services = {el["data-service-id"].split("|")[-1] for el in page.select(".price-row[data-service-id]")}
    for item in ARTICLES.values():
        if item.get("path") == path:
            assert item["code"] in services, (path, item["id"], item["code"])


def main():
    xml = ET.fromstring(fetch(HOME + "sitemap.xml"))
    pages = [el.text for el in xml.findall(".//{*}loc")]
    assert len(pages) == len(set(pages))
    assert set(pages) == {HOME} | {HOME + k + "/" for k in set(ARTICLES) | GROUPS}
    catalog = {item["path"] for item in ARTICLES.values() if "path" in item}
    with ThreadPoolExecutor(max_workers=3) as pool:
        results = list(pool.map(check_page, pages))
        assert len({title for title, _ in results}) == len(pages)
        assert len({description for _, description in results}) == len(pages)
        print(f"OK: {len(pages)} pages, {len(GROUPS)} groups, {len(ARTICLES)} articles", flush=True)
        files = sorted((SOURCE / "pictures").glob("scene-*.webp"))
        cells = {(v["illustrations"]["sheet"],v["illustrations"]["row"]) for v in ARTICLES.values()}
        assert len(cells) == len(ARTICLES) == 3 * len(files)
        list(pool.map(check_picture, files))
        print(f"OK: {len(files)} WebP atlases, {len(cells)*2} illustrations + captions")
        list(pool.map(check_catalog, sorted(catalog)))
        print(f"OK: {len(catalog)} catalog pages, {sum('path' in a for a in ARTICLES.values())} service links")


if __name__ == "__main__":
    main()
