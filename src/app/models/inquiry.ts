export type CateringService = 'pickup' | 'delivery' | 'buffet';

export interface CateringRequest {
  eventType: string;
  eventTime: string;
  service: CateringService;
  dietary: string;
  selections: {
    groupId: string;
    title: string;
    items: { id: string; name: string; description: string; image: string }[];
  }[];
}

export const cateringServiceLabels: Record<CateringService, string> = {
  pickup: 'Selbstabholung',
  delivery: 'Lieferung',
  buffet: 'Lieferung mit Buffet-Aufbau',
};

export interface Inquiry {
  id: string;
  /** Missing on records created before catering requests existed. */
  type?: 'offer' | 'catering';
  catering?: CateringRequest;
  createdAt: string;
  status: 'new' | 'contacted' | 'quoted' | 'closed';
  customer: {
    name: string;
    email: string;
    phone: string;
    eventDate: string;
    address: string;
    message: string;
  };
  guests: number | null;
  notes: string;
  emailStatus: 'pending' | 'not_configured' | 'accepted' | 'failed';
  items: {
    productId: string;
    name: string;
    image: string;
    description: string;
    quantity: number;
    priceMode: string;
    priceCents: number | null;
  }[];
}
export interface InquiryRevision {
  revision: number;
  content: Inquiry;
}
