import {
  ApplicationConfig,
  provideAppInitializer,
  inject,
  provideBrowserGlobalErrorListeners,
  provideZoneChangeDetection,
} from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import {
  RouterStateSnapshot,
  TitleStrategy,
  provideRouter,
  withInMemoryScrolling,
} from '@angular/router';
import { Injectable } from '@angular/core';

import { routes } from './app.routes';
import { ContentService } from './services/content.service';

/** Titles come from the editable page records via SeoService, as on the server. */
@Injectable()
class ContentTitleStrategy extends TitleStrategy {
  override updateTitle(_snapshot: RouterStateSnapshot): void {}
}

export const appConfig: ApplicationConfig = {
  providers: [
    provideAppInitializer(() => inject(ContentService).load()),
    provideBrowserGlobalErrorListeners(),
    { provide: TitleStrategy, useClass: ContentTitleStrategy },
    provideZoneChangeDetection({ eventCoalescing: true }),
    provideHttpClient(),
    provideRouter(
      routes,
      withInMemoryScrolling({
        scrollPositionRestoration: 'top',
        anchorScrolling: 'enabled',
      }),
    ),
  ],
};
