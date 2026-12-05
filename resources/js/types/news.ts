/** A headline from a football news feed; it links to the source. */
export type NewsItem = {
    title: string;
    url: string;
    source: string;
    image: string | null;
    /** Slugs of the Série A clubs the headline is about. */
    clubs: string[];
    published_at: string;
};

export type NewsClub = {
    slug: string;
    name: string;
    crest: string;
};
