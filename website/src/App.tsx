import React from 'react';
import { Navbar } from './components/Navbar';
import { Hero } from './components/Hero';
import {
  CodeShowcaseSection,
  FeaturesSection,
  FinalCtaSection,
  Footer,
  HowItWorksSection,
  LimitsSection,
  QuickStartSection,
  TwoSidesSection,
} from './components/Sections';

export const App: React.FC = () => (
  <div className="min-h-screen bg-[var(--bg)] text-[var(--text)]">
    <Navbar />
    <main>
      <Hero />
      <HowItWorksSection />
      <CodeShowcaseSection />
      <FeaturesSection />
      <TwoSidesSection />
      <QuickStartSection />
      <LimitsSection />
      <FinalCtaSection />
    </main>
    <Footer />
  </div>
);

export default App;
