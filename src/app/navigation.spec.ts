import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';
import { routes } from './app.routes';
import { ContentService } from './services/content.service';
import { NavbarComponent } from './components/navbar/navbar.component';

describe('Page switches', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [NavbarComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter(routes),
      ],
    });
    const site = TestBed.inject(ContentService);
    site.content.update((c) => ({
      ...c,
      navigation: { ...c.navigation, 'angebot-anfragen': false },
    }));
  });

  it('hides a switched-off page in the menu', () => {
    const fixture = TestBed.createComponent(NavbarComponent);
    fixture.detectChanges();
    const links = [
      ...fixture.nativeElement.querySelectorAll('a[href]'),
    ].map((a: HTMLAnchorElement) => a.getAttribute('href'));
    expect(links).not.toContain('/angebot-anfragen');
    expect(links).toContain('/catering-anfragen');
  });

  it('redirects the address of a switched-off page to the start page', async () => {
    const harness = await RouterTestingHarness.create();
    await harness.navigateByUrl('/angebot-anfragen');
    expect(TestBed.inject(Router).url).toBe('/');
  });
});
