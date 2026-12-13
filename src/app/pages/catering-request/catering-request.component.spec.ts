import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import {
  provideHttpClientTesting,
  HttpTestingController,
} from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { CateringRequestComponent } from './catering-request.component';

describe('Customer catering requests', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [CateringRequestComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
      ],
    }).compileComponents();
  });
  afterEach(() => TestBed.inject(HttpTestingController).verify());

  it('enforces group limits and sends only dish ids with the event details', async () => {
    const fixture = TestBed.createComponent(CateringRequestComponent);
    fixture.detectChanges();
    const c = fixture.componentInstance;
    const http = TestBed.inject(HttpTestingController);
    const spreads = c.groups().find((g) => g.maxChoices === 3)!;
    spreads.items.slice(0, 3).forEach((i) => c.toggle(i.id));
    const fourth = spreads.items[3];
    expect(c.blocked(spreads.id, 3, fourth.id)).toBeTrue();
    expect(c.blocked(spreads.id, 3, spreads.items[0].id)).toBeFalse();
    const warm = c.groups().find((g) => g.id === 'warm')!.items[0];
    c.toggle(warm.id);
    expect(c.count).toBe(4);
    Object.assign(c, {
      name: 'Ada',
      email: 'ada@example.test',
      eventDate: '2099-05-01',
      guests: 30,
      service: 'pickup',
      address: 'should not be sent',
      consent: true,
    });
    const done = c.submit();
    http.expectOne('/api/index.php?action=session').flush({ csrf: 't' });
    await Promise.resolve();
    const req = http.expectOne('/api/index.php?action=request-catering');
    expect(req.request.headers.get('X-CSRF-Token')).toBe('t');
    expect(req.request.body.dishes.length).toBe(4);
    expect(req.request.body.dishes).toContain(warm.id);
    expect(req.request.body.address).toBe('');
    expect(req.request.body.guests).toBe(30);
    req.flush({ id: 'inq-0123456789abcdef' });
    await done;
    expect(c.reference).toBe('inq-0123456789abcdef');
  });
});
