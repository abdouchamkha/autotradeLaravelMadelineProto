import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Loader2, Phone, Shield, Smartphone, Users, RefreshCw, Unlink } from 'lucide-react';
import { useToast } from '@/hooks/use-toast';

interface TelegramAccount {
    id: number;
    telegram_user_id: string;
    phone_number?: string;
    username?: string;
    first_name?: string;
    last_name?: string;
    is_authenticated: boolean;
    channels?: Channel[];
    last_sync_at?: string;
}

interface Channel {
    id: number;
    title: string;
    username?: string;
    type: string;
    participant_count: number;
    is_private?: boolean;
    is_member?: boolean;
    access_hash?: string;
}

interface Props {
    telegramAccount?: TelegramAccount;
    isAuthenticated: boolean;
    channels: Channel[];
}

type AuthStep = 'start' | 'phone' | 'code' | '2fa' | 'authenticated';

export default function TelegramIndex({ telegramAccount, isAuthenticated, channels }: Props) {
    const  toast  = useToast();
    const [step, setStep] = useState<AuthStep>(isAuthenticated ? 'authenticated' : 'start');
    const [loading, setLoading] = useState(false);
    const [phoneNumber, setPhoneNumber] = useState('');
    const [verificationCode, setVerificationCode] = useState('');
    const [password2FA, setPassword2FA] = useState('');
    const [sessionFile, setSessionFile] = useState('');
    const [error, setError] = useState('');
    const [channelList, setChannelList] = useState<Channel[]>(channels);
    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState<Channel[]>([]);
    const [selectedChannel, setSelectedChannel] = useState<Channel | null>(null);
    const [channelMessages, setChannelMessages] = useState<any[]>([]);
    const [showSearch, setShowSearch] = useState(false);
    const [joinChannelInput, setJoinChannelInput] = useState('');

    const handleStartAuth = async () => {
        setLoading(true);
        setError('');

        try {
            const response = await fetch('/telegram/start-auth', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                credentials: 'same-origin',
                body: JSON.stringify({}) // Empty object but needed for Laravel to parse the request properly
            });

            const result = await response.json();
            console.log('Start Auth Response:', result);

            if (result.status === 'phone_required') {
                console.log('Setting session file:', result.session_file);
                setSessionFile(result.session_file);
                setStep('phone');
                toast.success('Please enter your phone number');
            } else if (result.status === 'authenticated') {
                setStep('authenticated');
                toast.success(result.message);
                router.reload({ only: ['telegramAccount', 'isAuthenticated', 'channels'] });
            } else {
                console.log('Unexpected status:', result.status);
                setError(result.message || 'Something went wrong');
            }
        } catch (err) {
            console.error('Start Auth Exception:', err);
            setError('Failed to start authentication');
        } finally {
            setLoading(false);
        }
    };

    const handleSendPhone = async () => {
        if (!phoneNumber.trim()) {
            setError('Please enter your phone number');
            return;
        }

        // Validate phone number format
        if (!phoneNumber.startsWith('+') || phoneNumber.length < 10) {
            setError('Please enter a valid phone number in international format (e.g., +1234567890)');
            return;
        }

        setLoading(true);
        setError('');

        try {
            const response = await fetch('/telegram/send-phone', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    phone_number: phoneNumber,
                    session_file: sessionFile,
                })
            });

            const result = await response.json();
            console.log('Send Phone Response:', result);

            if (result.status === 'code_required') {
                setStep('code');
                toast.success('Verification code sent successfully');
            } else {
                setError(result.message || 'Something went wrong');
            }
        } catch (err) {
            setError('Failed to send verification code');
        } finally {
            setLoading(false);
        }
    };

    const handleVerifyCode = async () => {
        if (!verificationCode.trim()) {
            setError('Please enter the verification code');
            return;
        }

        setLoading(true);
        setError('');

        try {
            await router.post('/telegram/verify-code', {
                code: verificationCode,
                session_file: sessionFile,
                phone_number: phoneNumber,
            }, {
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'authenticated') {
                        setStep('authenticated');
                        toast.success(result.message);
                        router.reload({ only: ['telegramAccount', 'isAuthenticated', 'channels'] });
                    } else if (result.status === '2fa_required') {
                        setStep('2fa');
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            setError('Failed to verify code');
        } finally {
            setLoading(false);
        }
    };

    const handleVerify2FA = async () => {
        if (!password2FA.trim()) {
            setError('Please enter your 2FA password');
            return;
        }

        setLoading(true);
        setError('');

        try {
            await router.post('/telegram/verify-2fa', {
                password: password2FA,
                session_file: sessionFile,
            }, {
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'authenticated') {
                        setStep('authenticated');
                        toast.success(result.message);
                        router.reload({ only: ['telegramAccount', 'isAuthenticated', 'channels'] });
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            setError('Failed to verify 2FA password');
        } finally {
            setLoading(false);
        }
    };

    const handleRefreshChannels = async () => {
        setLoading(true);

        try {
            await router.post('/telegram/refresh-channels', {}, {
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'success') {
                        setChannelList(result.channels);
                        toast.success('Channels refreshed successfully');
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            setError('Failed to refresh channels');
        } finally {
            setLoading(false);
        }
    };

    const handleDisconnect = async () => {
        if (!confirm('Are you sure you want to disconnect your Telegram account?')) {
            return;
        }

        setLoading(true);

        try {
            await router.delete('/telegram/disconnect', {
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'success') {
                        setStep('start');
                        setChannelList([]);
                        toast.success(result.message);
                        router.reload({ only: ['telegramAccount', 'isAuthenticated', 'channels'] });
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            setError('Failed to disconnect account');
        } finally {
            setLoading(false);
        }
    };

    const handleSearchChannels = async () => {
        if (!searchQuery.trim() || searchQuery.length < 3) {
            setError('Please enter at least 3 characters to search');
            return;
        }

        setLoading(true);
        setError('');

        try {
            await router.post('/telegram/search-channels', {
                query: searchQuery,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'success') {
                        setSearchResults(result.channels);
                        toast.success(`Found ${result.channels.length} channels`);
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    console.error('Search error:', errors);
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            console.error('Search error:', err);
            setError('Failed to search channels');
        } finally {
            setLoading(false);
        }
    };

    const handleJoinChannel = async (channelIdentifier: string) => {
        setLoading(true);
        setError('');

        try {
            await router.post('/telegram/join-channel', {
                channel_identifier: channelIdentifier,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'success') {
                        toast.success(result.message);
                        // Refresh channels after joining
                        handleRefreshChannels();
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    console.error('Join error:', errors);
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            setError('Failed to join channel');
        } finally {
            setLoading(false);
        }
    };

    const handleGetChannelMessages = async (channelId: number) => {
        setLoading(true);
        setError('');

        try {
            await router.post('/telegram/get-channel-messages', {
                channel_id: channelId,
                limit: 50,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (response) => {
                    const result = response as any;
                    if (result.status === 'success') {
                        setChannelMessages(result.messages);
                        toast.success(`Retrieved ${result.messages.length} messages`);
                    } else {
                        setError(result.message || 'Something went wrong');
                    }
                },
                onError: (errors) => {
                    console.error('Get messages error:', errors);
                    setError(Object.values(errors)[0] as string);
                }
            });
        } catch (err) {
            setError('Failed to get channel messages');
        } finally {
            setLoading(false);
        }
    };

    const renderAuthStep = () => {
        switch (step) {
            case 'start':
                return (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Smartphone className="h-5 w-5" />
                                Connect Telegram Account
                            </CardTitle>
                            <CardDescription>
                                Connect your Telegram account to access your private channels and receive trading signals.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button onClick={handleStartAuth} disabled={loading} className="w-full">
                                {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                Start Authentication
                            </Button>
                        </CardContent>
                    </Card>
                );

            case 'phone':
                return (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Phone className="h-5 w-5" />
                                Enter Phone Number
                            </CardTitle>
                            <CardDescription>
                                Enter your phone number to receive a verification code.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="space-y-2">
                                <Input
                                    type="tel"
                                    placeholder="+1234567890"
                                    value={phoneNumber}
                                    onChange={(e) => {
                                        // Only allow digits and plus sign
                                        const value = e.target.value.replace(/[^\d+]/g, '');
                                        // Ensure plus sign is only at the start
                                        const formatted = value.startsWith('+')
                                            ? value
                                            : value ? '+' + value : '';
                                        setPhoneNumber(formatted);
                                    }}
                                    disabled={loading}
                                />
                                <p className="text-sm text-muted-foreground">
                                    Enter your phone number in international format (e.g., +1234567890)
                                </p>
                            </div>
                            <Button onClick={handleSendPhone} disabled={loading} className="w-full">
                                {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                Send Code
                            </Button>
                        </CardContent>
                    </Card>
                );

            case 'code':
                return (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Smartphone className="h-5 w-5" />
                                Enter Verification Code
                            </CardTitle>
                            <CardDescription>
                                Enter the verification code sent to {phoneNumber}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Input
                                type="text"
                                placeholder="12345"
                                value={verificationCode}
                                onChange={(e) => setVerificationCode(e.target.value)}
                                disabled={loading}
                            />
                            <Button onClick={handleVerifyCode} disabled={loading} className="w-full">
                                {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                Verify Code
                            </Button>
                        </CardContent>
                    </Card>
                );

            case '2fa':
                return (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Shield className="h-5 w-5" />
                                Two-Factor Authentication
                            </CardTitle>
                            <CardDescription>
                                Enter your 2FA password to complete authentication.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Input
                                type="password"
                                placeholder="2FA Password"
                                value={password2FA}
                                onChange={(e) => setPassword2FA(e.target.value)}
                                disabled={loading}
                            />
                            <Button onClick={handleVerify2FA} disabled={loading} className="w-full">
                                {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                Verify Password
                            </Button>
                        </CardContent>
                    </Card>
                );

            case 'authenticated':
                return (
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center justify-between">
                                    <span className="flex items-center gap-2">
                                        <Users className="h-5 w-5" />
                                        Telegram Account
                                    </span>
                                    <Badge variant="secondary">Connected</Badge>
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {telegramAccount && (
                                    <div className="space-y-2">
                                        <p><strong>Name:</strong> {telegramAccount.first_name} {telegramAccount.last_name}</p>
                                        {telegramAccount.username && (
                                            <p><strong>Username:</strong> @{telegramAccount.username}</p>
                                        )}
                                        {telegramAccount.phone_number && (
                                            <p><strong>Phone:</strong> {telegramAccount.phone_number}</p>
                                        )}
                                        {telegramAccount.last_sync_at && (
                                            <p><strong>Last Sync:</strong> {new Date(telegramAccount.last_sync_at).toLocaleString()}</p>
                                        )}
                                    </div>
                                )}
                                <div className="flex gap-2">
                                    <Button onClick={handleRefreshChannels} disabled={loading} variant="outline">
                                        {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                        <RefreshCw className="mr-2 h-4 w-4" />
                                        Refresh Channels
                                    </Button>
                                    <Button onClick={() => setShowSearch(!showSearch)} disabled={loading} variant="outline">
                                        Search Channels
                                    </Button>
                                    <Button onClick={handleDisconnect} disabled={loading} variant="destructive">
                                        <Unlink className="mr-2 h-4 w-4" />
                                        Disconnect
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>

                        {showSearch && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Search & Join Channels</CardTitle>
                                    <CardDescription>
                                        Search for public channels or join by username/invite link
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="flex gap-2">
                                        <Input
                                            placeholder="Search channels..."
                                            value={searchQuery}
                                            onChange={(e) => setSearchQuery(e.target.value)}
                                            disabled={loading}
                                        />
                                        <Button onClick={handleSearchChannels} disabled={loading}>
                                            {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                            Search
                                        </Button>
                                    </div>

                                    <div className="flex gap-2">
                                        <Input
                                            placeholder="Username or invite link (e.g., @channel or t.me/+hash)"
                                            value={joinChannelInput}
                                            onChange={(e) => setJoinChannelInput(e.target.value)}
                                            disabled={loading}
                                        />
                                        <Button
                                            onClick={() => handleJoinChannel(joinChannelInput)}
                                            disabled={loading || !joinChannelInput.trim()}
                                        >
                                            {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                            Join
                                        </Button>
                                    </div>

                                    {searchResults.length > 0 && (
                                        <div className="space-y-2">
                                            <h4 className="font-medium">Search Results:</h4>
                                            {searchResults.map((channel) => (
                                                <div key={channel.id} className="flex items-center justify-between p-3 border rounded-lg">
                                                    <div>
                                                        <h5 className="font-medium">{channel.title}</h5>
                                                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                                            {channel.username && <span>@{channel.username}</span>}
                                                            <Badge variant="outline" className="text-xs">
                                                                {channel.type}
                                                            </Badge>
                                                            <span>{channel.participant_count} members</span>
                                                            {channel.is_private && <Badge variant="secondary" className="text-xs">Private</Badge>}
                                                        </div>
                                                    </div>
                                                    <Button
                                                        onClick={() => handleJoinChannel(channel.username || channel.id.toString())}
                                                        disabled={loading}
                                                        size="sm"
                                                    >
                                                        Join
                                                    </Button>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>Accessible Channels ({channelList.length})</CardTitle>
                                <CardDescription>
                                    These are the channels you have access to, including private ones.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {channelList.length > 0 ? (
                                    <div className="space-y-3">
                                        {channelList.map((channel) => (
                                            <div key={channel.id} className="flex items-center justify-between p-3 border rounded-lg">
                                                <div>
                                                    <h4 className="font-medium">{channel.title}</h4>
                                                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                                        {channel.username && <span>@{channel.username}</span>}
                                                        <Badge variant="outline" className="text-xs">
                                                            {channel.type}
                                                        </Badge>
                                                        <span>{channel.participant_count} members</span>
                                                    </div>
                                                </div>
                                                <div className="flex gap-2">
                                                    <Button
                                                        onClick={() => {
                                                            setSelectedChannel(channel);
                                                            handleGetChannelMessages(channel.id);
                                                        }}
                                                        disabled={loading}
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        View Messages
                                                    </Button>
                                                    <Badge variant="secondary">Accessible</Badge>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-muted-foreground">No channels found. Try refreshing or make sure you have access to some channels.</p>
                                )}
                            </CardContent>
                        </Card>

                        {selectedChannel && channelMessages.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Messages from {selectedChannel.title}</CardTitle>
                                    <CardDescription>
                                        Recent messages from this channel (showing {channelMessages.length} messages)
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <div className="space-y-3 max-h-96 overflow-y-auto">
                                        {channelMessages.map((message) => (
                                            <div key={message.id} className="p-3 border rounded-lg">
                                                <div className="flex items-center justify-between text-sm text-muted-foreground mb-2">
                                                    <span>Message ID: {message.id}</span>
                                                    <span>{new Date(message.date * 1000).toLocaleString()}</span>
                                                </div>
                                                <p className="text-sm">{message.message}</p>
                                            </div>
                                        ))}
                                    </div>
                                    <div className="mt-4">
                                        <Button
                                            onClick={() => handleGetChannelMessages(selectedChannel.id)}
                                            disabled={loading}
                                            variant="outline"
                                            size="sm"
                                        >
                                            {loading && <Loader2 className="mr-2 h-4 w-4 animate-spin" />}
                                            Refresh Messages
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                );

            default:
                return null;
        }
    };

    return (
        <AppLayout>
            <Head title="Telegram Integration" />

            <div className="py-12">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                        <div className="p-6 space-y-6">
                            <div>
                                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">
                                    Telegram Integration
                                </h1>
                                <p className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                                    Connect your Telegram account to access private channels and receive trading signals.
                                </p>
                            </div>

                            {error && (
                                <Alert variant="destructive">
                                    <AlertDescription>{error}</AlertDescription>
                                </Alert>
                            )}

                            {renderAuthStep()}
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
