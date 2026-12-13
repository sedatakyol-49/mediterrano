import { DOCUMENT } from '@angular/common';
import { Injectable, effect, inject, signal } from '@angular/core';
import { Meta, Title } from '@angular/platform-browser';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs';
import { ContentService } from './content.service';

@Injectable({ providedIn: 'root' })
export class SeoService {
  private readonly router = inject(Router);
  private readonly meta = inject(Meta);
  private readonly title = inject(Title);
  private readonly document = inject(DOCUMENT);
  private readonly site = inject(ContentService);
  private readonly path = signal(this.router.url);
  private readonly baseUrl = 'https://mediterrano-em.de';

  constructor() {
    this.router.events
      .pipe(filter((event) => event instanceof NavigationEnd))
      .subscribe(() => this.path.set(this.router.url));
    effect(() => this.update());
  }

  private update(): void {
    const path = this.path().split(/[?#]/)[0];
    const page = this.site
      .content()
      .pages.find((page) => page.id === (path.slice(1) || 'home'));
    const settings = this.site.settings();
    const privatePage = path.startsWith('/admin') || this.site.preview();
    const title = privatePage
      ? 'Verwaltung | ' + settings['businessName']
      : (page?.title ?? settings['businessName']);
    const description = page?.description ?? '';
    this.title.setTitle(title);
    this.meta.updateTag({ name: 'description', content: description });
    this.meta.updateTag({
      name: 'robots',
      content: privatePage
        ? 'noindex,nofollow'
        : 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1',
    });
    const canonical = this.baseUrl + (path === '/' ? '' : path);
    for (const [property, content] of Object.entries({
      'og:title': title,
      'og:description': description,
      'og:url': canonical,
      'og:type': 'website',
      'og:image': settings['heroImage']
        ? this.baseUrl + '/' + settings['heroImage']
        : '',
    })) {
      this.meta.updateTag({ property, content });
    }
    this.meta.updateTag({ name: 'twitter:title', content: title });
    this.meta.updateTag({ name: 'twitter:description', content: description });
    this.meta.updateTag({
      name: 'twitter:image',
      content: settings['heroImage']
        ? this.baseUrl + '/' + settings['heroImage']
        : '',
    });
    let link = this.document.querySelector<HTMLLinkElement>(
      'link[rel="canonical"]',
    );
    if (!link) {
      link = this.document.createElement('link');
      link.rel = 'canonical';
      this.document.head.appendChild(link);
    }
    link.href = canonical;
    // Structured data comes complete from the server (backend/seo.php) for the
    // requested page; replacing it here would drop opening hours, menu and catering.
    if (privatePage)
      this.document
        .querySelectorAll('script[type="application/ld+json"]')
        .forEach((script) => script.remove());
  }
}
