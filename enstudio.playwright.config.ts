// Plain object config (no runtime import needed) for the managed Playwright fixture.
export default {
    testDir: './e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 30000,
    reporter: 'list',
    use: {
        baseURL: 'http://127.0.0.1:4317',
        trace: 'off',
    },
    webServer: {
        command: 'node e2e/fixture-server.mjs',
        url: 'http://127.0.0.1:4317/health',
        reuseExistingServer: false,
        timeout: 20000,
    },
    projects: [
        {
            name: 'desktop',
            use: { browserName: 'chromium', viewport: { width: 1366, height: 900 } },
        },
        {
            name: 'mobile',
            use: { browserName: 'chromium', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
        },
    ],
};
