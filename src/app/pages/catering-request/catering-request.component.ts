import { CommonModule } from '@angular/common';
import { Component, computed, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { ContentService } from '../../services/content.service';
import {
  CateringService,
  cateringServiceLabels,
} from '../../models/inquiry';

@Component({
  standalone: true,
  imports: [CommonModule, FormsModule, RouterLink],
  templateUrl: './catering-request.component.html',
  styleUrl: './catering-request.component.scss',
})
export class CateringRequestComponent {
  readonly site = inject(ContentService);
  private readonly http = inject(HttpClient);
  readonly eventTypes = [
    'Geburtstag',
    'Hochzeit',
    'Firmenfeier',
    'Familienfeier',
    'Taufe / Beschneidung',
    'Trauerfeier',
    'Sonstiges',
  ];
  readonly services = Object.entries(cateringServiceLabels) as [
    CateringService,
    string,
  ][];
  readonly highlights = [
    'Hausgemacht mit Liebe',
    'Frische Zutaten',
    'Mediterraner Genuss',
    'Für jeden Anlass',
  ];
  readonly brochure = [
    {
      src: 'assets/catering/catering-broschuere-aussen.jpg',
      alt: 'Mediterrano Catering-Broschüre, Titelseite',
    },
    {
      src: 'assets/catering/catering-broschuere-innen.jpg',
      alt: 'Mediterrano Catering-Broschüre, Menü mit allen Gerichten',
    },
  ];
  readonly minDate = localDate();
  /** Selected dish ids. */
  picked = new Set<string>();
  eventType = '';
  eventDate = '';
  eventTime = '';
  guests: number | null = null;
  service: CateringService = 'delivery';
  address = '';
  name = '';
  email = '';
  phone = '';
  dietary = '';
  message = '';
  consent = false;
  website = '';
  busy = false;
  error = '';
  reference = '';
  whatsappUrl = '';
  private readonly requestKey = Array.from(
    crypto.getRandomValues(new Uint8Array(16)),
    (v) => v.toString(16).padStart(2, '0'),
  ).join('');
  readonly groups = this.site.cateringGroups;
  private readonly allItems = computed(() =>
    this.groups().flatMap((g) => g.items),
  );

  get selection() {
    return this.groups()
      .map((g) => ({
        ...g,
        items: g.items.filter((i) => this.picked.has(i.id)),
      }))
      .filter((g) => g.items.length);
  }
  get count() {
    return this.allItems().filter((i) => this.picked.has(i.id)).length;
  }
  countIn(groupId: string) {
    return (
      this.groups()
        .find((g) => g.id === groupId)
        ?.items.filter((i) => this.picked.has(i.id)).length ?? 0
    );
  }
  /** A dish can't be added once its group reached the limit. */
  blocked(groupId: string, maxChoices: number, itemId: string) {
    return (
      maxChoices > 0 &&
      !this.picked.has(itemId) &&
      this.countIn(groupId) >= maxChoices
    );
  }
  toggle(id: string) {
    if (this.picked.has(id)) this.picked.delete(id);
    else this.picked.add(id);
    this.picked = new Set(this.picked);
  }
  showSelection() {
    document
      .getElementById('catering-details')
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  async submit() {
    if (this.busy || this.reference) return;
    this.error = '';
    if (!this.count) {
      this.error = 'Bitte wählen Sie mindestens ein Gericht aus.';
      return;
    }
    if (!Number.isInteger(this.guests) || this.guests! < 1) {
      this.error = 'Bitte die Personenzahl angeben.';
      return;
    }
    this.busy = true;
    try {
      const session = await firstValueFrom(
        this.http.get<{ csrf: string }>('/api/index.php?action=session'),
      );
      const result = await firstValueFrom(
        this.http.post<{ id: string }>(
          '/api/index.php?action=request-catering',
          {
            requestKey: this.requestKey,
            name: this.name,
            email: this.email,
            phone: this.phone,
            eventDate: this.eventDate,
            eventTime: this.eventTime,
            eventType: this.eventType,
            guests: this.guests,
            service: this.service,
            address: this.service === 'pickup' ? '' : this.address,
            dietary: this.dietary,
            message: this.message,
            consent: this.consent,
            website: this.website,
            dishes: this.allItems()
              .filter((i) => this.picked.has(i.id))
              .map((i) => i.id),
          },
          { headers: { 'X-CSRF-Token': session.csrf } },
        ),
      );
      this.reference = result.id;
      const phone = this.site.whatsappNumber();
      if (phone)
        this.whatsappUrl =
          'https://wa.me/' +
          phone +
          '?text=' +
          encodeURIComponent(
            `Guten Tag! Ich habe eine Cateringanfrage gestellt. Referenz: ${result.id}. Name: ${this.name}. ` +
              `${this.guests} Personen am ${this.eventDate.split('-').reverse().join('.')}.\n` +
              this.selection
                .map((g) => `${g.title}: ${g.items.map((i) => i.name).join(', ')}`)
                .join('\n'),
          );
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (error) {
      this.error =
        error instanceof HttpErrorResponse
          ? error.error?.message ||
            'Die Anfrage konnte nicht bestätigt werden. Bitte erneut versuchen; dieselbe Anfrage wird nicht doppelt gespeichert.'
          : 'Bitte erneut versuchen.';
    } finally {
      this.busy = false;
    }
  }
}

function localDate() {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
