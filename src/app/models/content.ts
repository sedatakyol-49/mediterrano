export interface Product {
  id: string;
  categoryId: string;
  name: string;
  description: string;
  priceMode: 'fixed' | 'person' | 'weight' | 'request';
  priceCents: number | null;
  image: string;
  imageAlt: string;
  visible: boolean;
  featured: boolean;
  deli: boolean;
  breakfast: boolean;
}

export interface Category {
  id: string;
  title: string;
  description: string;
  visible: boolean;
}

export interface ContentPage {
  id: string;
  title: string;
  description: string;
  body: string;
}

export interface CateringGroup {
  id: string;
  title: string;
  description: string;
  image: string;
  /** Maximum selectable dishes in this group; 0 means unlimited. */
  maxChoices: number;
  visible: boolean;
}

export interface CateringItem {
  id: string;
  groupId: string;
  name: string;
  description: string;
  image: string;
  imageAlt: string;
  visible: boolean;
}

export interface CateringMenu {
  intro: string;
  groups: CateringGroup[];
  items: CateringItem[];
}

export interface SiteContent {
  categories: Category[];
  products: Product[];
  settings: Record<string, string>;
  pages: ContentPage[];
  catering: CateringMenu;
  /** On/off per switchable page; missing entries count as on. */
  navigation?: Partial<Record<NavPageId, boolean>>;
}

export type NavPageId =
  | 'angebot-anfragen'
  | 'catering-anfragen'
  | 'produkte'
  | 'ueber-uns'
  | 'kontakt';

export const navPages: { id: NavPageId; title: string }[] = [
  { id: 'angebot-anfragen', title: 'Angebot anfragen' },
  { id: 'catering-anfragen', title: 'Catering anfragen' },
  { id: 'produkte', title: 'Speisekarte' },
  { id: 'ueber-uns', title: 'Über uns' },
  { id: 'kontakt', title: 'Kontakt' },
];

export interface ContentRevision {
  revision: number;
  content: SiteContent;
}

export interface MediaItem {
  id: string;
  path: string;
  name: string;
  alt: string;
}

export interface AdminSession {
  user: { id: number; email: string } | null;
  csrf: string;
}

export function priceLabel(product: Product): string {
  if (product.priceMode === 'weight') return 'Preis nach Gewicht';
  if (product.priceMode === 'request' || product.priceCents === null) return '';
  const price = new Intl.NumberFormat('de-DE', {
    style: 'currency',
    currency: 'EUR',
  }).format(product.priceCents / 100);
  return product.priceMode === 'person' ? `${price} / Person` : price;
}
