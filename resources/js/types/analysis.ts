export type AnalysisStatus =
    | 'pending'
    | 'processing'
    | 'succeeded'
    | 'failed'
    | 'cannot_assess';

export type Verdict = 'foul' | 'no_foul' | null;

export type MatchFolder = {
    id: number;
    name: string;
};
